<?php

use App\Enums\UserRole;
use App\Filament\Auth\Login as CompanyLogin;
use App\Filament\Platform\Auth\Login as PlatformLogin;
use App\Filament\Platform\Pages\CreateCompany;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Stage;
use App\Models\Tenant;
use App\Models\User;
use App\Support\InitialContent;
use App\Support\TenantSettings;
use App\Support\TenantUrl;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\HostBrowser;
use Tests\TestCase;

/*
 * The only tests of the screen that create a company for real, one each: every creation makes a database. It has
 * the test prefix and is dropped at the end of each test by the arrangement (`TwoTenants`).
 */

beforeEach(function () {
    config(['session.driver' => 'database']);
});

/**
 * A browser with the person of the platform signed in and the page "Nova empresa" open.
 */
function browserOnNewCompany(TestCase $test): HostBrowser
{
    $browser = new HostBrowser($test);
    $browser->get(platformUrl('/login'))->assertOk();
    enterPlatform($browser, platformPerson());
    $browser->get(platformUrl('/nova-empresa'))->assertOk();

    return $browser;
}

/**
 * Fills the form of the page already open and sends it.
 *
 * @return TestResponse<Response>
 */
function sendNewCompany(HostBrowser $browser): TestResponse
{
    return $browser->update(CreateCompany::class, [
        'data.name' => 'Empresa Inventada',
        'data.subdomain' => 'inventada',
        'data.admin_name' => 'Bia Inventada',
        'data.admin_email' => 'bia@example.com',
    ], 'create')->assertOk();
}

/**
 * The four values the answer of the creation shows, in the order of the screen.
 *
 * @param  TestResponse<Response>  $response
 * @return array{url: string, email: string, password: string, secret: string}
 */
function deliveredValues(TestResponse $response): array
{
    preg_match_all('/<input\b[^>]*data-delivery-value[^>]*>/s', (string) $response->json('components.0.effects.html'), $fields);

    $values = array_map(function (string $field): string {
        preg_match('/\svalue="([^"]*)"/', $field, $value);

        return html_entity_decode($value[1] ?? '', ENT_QUOTES);
    }, $fields[0]);

    expect($values)->toHaveCount(4)->each->not->toBe('');

    return array_combine(['url', 'email', 'password', 'secret'], $values);
}

/**
 * What a company holds, to compare before and after.
 *
 * @return array<string, mixed>
 */
function companyContents(Tenant $tenant): array
{
    return inTenant($tenant, fn (): array => [
        'users' => User::query()->count(),
        'roles' => Role::query()->count(),
        'stages' => Stage::query()->count(),
        'settings' => Setting::query()->count(),
        'sessions' => DB::table('sessions')->count(),
        'secret' => TenantSettings::integrationSecret(),
    ]);
}

/**
 * The central sessions as they are stored, already decoded.
 */
function storedPlatformSessions(): string
{
    return DB::connection((string) config('tenancy.database.central_connection'))->table('sessions')->pluck('payload')
        ->map(fn (string $payload): string => (string) base64_decode($payload, true))
        ->implode("\n");
}

test('creating a company on the screen creates only it, ready, with the first person as Super Admin, and touches neither a nor b', function () {
    foreach ([$this->a, $this->b] as $tenant) {
        inTenant($tenant, function () use ($tenant): void {
            app(InitialContent::class)->install();
            User::factory()->create(['email' => 'bia@example.com']);
            useIntegrationSecret('segredo-inventado-de-'.$tenant->id);
        });
    }

    $before = [companyContents($this->a), companyContents($this->b)];
    $companies = Tenant::query()->pluck('id');

    $browser = browserOnNewCompany($this);
    $response = sendNewCompany($browser);
    $delivery = deliveredValues($response);

    // The creation leaves the addresses of the page on the central domain.
    expect((string) $response->json('components.0.effects.html'))->toContain('href="'.platformUrl('/empresas').'"');

    // The process is back to the central context and the next creation of the subdomain is not held back.
    expect(tenant())->toBeNull();
    $lock = Cache::lock('platform:create-company:inventada', 60);
    expect($lock->get())->toBeTrue();
    $lock->release();

    expect(Tenant::query()->pluck('id')->diff($companies)->values()->all())->toBe(['inventada']);

    $company = Tenant::query()->findOrFail('inventada');
    $inside = inTenant($company, fn (): array => [
        'people' => User::query()->get()->map(fn (User $user): array => [$user->name, $user->email, $user->getRoleNames()->all()])->all(),
        'password' => User::query()->firstOrFail()->password,
        'secret' => TenantSettings::integrationSecret(),
        'sessions' => DB::table('sessions')->count(),
    ]);

    expect($company->isReady())->toBeTrue()
        ->and($company->name)->toBe('Empresa Inventada')
        ->and($inside['people'])->toBe([['Bia Inventada', 'bia@example.com', [UserRole::SuperAdmin->value]]])
        ->and($inside['sessions'])->toBe(0)
        ->and($delivery['url'])->toBe(TenantUrl::base($company))
        ->and($delivery['email'])->toBe('bia@example.com')
        ->and(Hash::check($delivery['password'], $inside['password']))->toBeTrue()
        ->and($delivery['secret'])->toBe($inside['secret'])
        ->and([companyContents($this->a), companyContents($this->b)])->toBe($before);

    // Still signed in on the platform, with no new login.
    $browser->get(platformUrl())->assertOk();
});

test('the password and the secret of the delivery stay out of the log and of the session', function () {
    Mail::fake();
    Notification::fake();

    $logged = '';
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
        $logged .= $event->message."\n".print_r(array_map(
            fn (mixed $value): mixed => $value instanceof Throwable ? (string) $value.print_r($value->getTrace(), true) : $value,
            $event->context,
        ), true);
    });
    Log::info('controle do ouvinte');

    $browser = browserOnNewCompany($this);
    $response = sendNewCompany($browser);
    $delivery = deliveredValues($response);

    $rightAfter = storedPlatformSessions();
    $next = (string) $browser->get(platformUrl('/nova-empresa'))->assertOk()->getContent();
    $home = (string) $browser->get(platformUrl())->assertOk()->getContent();

    expect($logged)->toContain('controle do ouvinte')
        ->and($rightAfter)->toContain('_token')
        // The answer that carries the two values is not kept by the browser either.
        ->and((string) $response->headers->get('Cache-Control'))->toContain('no-store');

    foreach ([$delivery['password'], $delivery['secret']] as $value) {
        // Once in the answer, and only on the screen.
        expect((string) $response->json('components.0.snapshot'))->not->toContain($value)
            ->and((string) json_encode($response->json('components.0.effects.dispatches')))->not->toContain($value)
            ->and($logged)->not->toContain($value)
            ->and($rightAfter)->not->toContain($value)
            ->and(storedPlatformSessions())->not->toContain($value)
            ->and($next)->not->toContain($value)
            ->and($home)->not->toContain($value);
    }

    expect($rightAfter)->not->toContain('filament.notifications')
        ->and(DB::table('jobs')->count())->toBe(0);
    Mail::assertNothingOutgoing();
    Notification::assertNothingSent();

    // Nor does the same browser take them to a or b: not on the page, not in the session kept in each database.
    foreach ([$this->a, $this->b] as $tenant) {
        $page = (string) $browser->get(tenantUrl($tenant, '/admin/login'))->assertOk()->getContent();
        $stored = inTenant($tenant, fn (): string => DB::table('sessions')->pluck('payload')
            ->map(fn (string $payload): string => (string) base64_decode($payload, true))
            ->implode("\n"));

        expect($stored)->toContain('_token');

        foreach ([$delivery['password'], $delivery['secret']] as $value) {
            expect($page)->not->toContain($value)
                ->and($stored)->not->toContain($value);
        }
    }
});

test('a second submission of the same subdomain, after the first ends, is refused', function () {
    $browser = browserOnNewCompany($this);
    $delivery = deliveredValues(sendNewCompany($browser));

    $second = sendNewCompany($browser);
    $errors = json_decode((string) $second->json('components.0.snapshot'), true)['memo']['errors'];

    expect(array_keys($errors))->toBe(['data.subdomain'])
        ->and($errors['data.subdomain'][0])->toContain('já é usado por outra empresa')
        ->and((string) $second->json('components.0.effects.html'))->not->toContain('data-delivery')
        ->and(Tenant::query()->ready()->whereKey('inventada')->count())->toBe(1)
        // The company of the first one is untouched.
        ->and(inTenant(Tenant::query()->findOrFail('inventada'), fn (): ?string => TenantSettings::integrationSecret()))->toBe($delivery['secret']);
});

test('the first person enters the created company with the delivered password', function () {
    inTenant($this->a, function (): void {
        app(InitialContent::class)->installPermissionsAndRoles();
        User::factory()->create(['email' => 'bia@example.com'])->assignRole(UserRole::SuperAdmin->value);
    });

    $delivery = deliveredValues(sendNewCompany(browserOnNewCompany($this)));
    $company = Tenant::query()->findOrFail('inventada');
    $credentials = ['data.email' => $delivery['email'], 'data.password' => $delivery['password']];
    $failed = ['data.email' => [__('filament-panels::auth/pages/login.messages.failed')]];

    $person = new HostBrowser($this);
    $person->get($delivery['url'].'/admin/login')->assertOk();
    $person->update(CompanyLogin::class, $credentials, 'authenticate')->assertOk();
    $person->get(tenantUrl($company, '/admin/atendimento'))->assertOk();

    expect(auth('web')->user()?->email)->toBe('bia@example.com');

    foreach ([[platformUrl('/login'), PlatformLogin::class], [tenantUrl($this->a, '/admin/login'), CompanyLogin::class]] as [$url, $login]) {
        $elsewhere = new HostBrowser($this);
        $elsewhere->get($url)->assertOk();
        $refused = $elsewhere->update($login, $credentials, 'authenticate')->assertOk();

        expect(json_decode((string) $refused->json('components.0.snapshot'), true)['memo']['errors'])->toBe($failed);
    }
});

test('no domain is written by hand in this file', function () {
    $source = (string) file_get_contents(__FILE__);

    expect($source)->not->toContain((string) config('tenancy.product_domain'))
        ->not->toMatch('~https?://[a-z0-9]~i');
});
