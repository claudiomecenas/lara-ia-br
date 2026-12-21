<?php

use App\Enums\UserRole;
use App\Filament\Auth\Login as CompanyLogin;
use App\Filament\Pages\Atendimento;
use App\Filament\Platform\Auth\Login as PlatformLogin;
use App\Filament\Platform\Pages\Home;
use App\Http\Middleware\BindSessionToTenant;
use App\Models\Stage;
use App\Models\Tenant;
use App\Models\User;
use App\Support\InitialContent;
use Filament\Facades\Filament;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\HostBrowser;

/**
 * Creates a Super Admin in the given company and returns the id. Nobody is signed in.
 */
function companyPerson(Tenant $tenant, string $email, string $password = 'senha-inventada'): int
{
    return inTenant($tenant, function () use ($email, $password): int {
        app(InitialContent::class)->installPermissionsAndRoles();

        $user = User::factory()->create(['email' => $email, 'password' => $password]);
        $user->assignRole(UserRole::SuperAdmin->value);

        return $user->id;
    });
}

/**
 * Opens the login of the company and sends the form.
 *
 * @return TestResponse<Response>
 */
function tryCompany(HostBrowser $browser, Tenant $tenant, string $email, string $password): TestResponse
{
    $browser->get(tenantUrl($tenant, '/admin/login'))->assertOk();

    return $browser->update(CompanyLogin::class, ['data.email' => $email, 'data.password' => $password], 'authenticate')->assertOk();
}

/**
 * Opens the login of the platform and sends the form.
 *
 * @return TestResponse<Response>
 */
function tryPlatform(HostBrowser $browser, string $email, string $password): TestResponse
{
    $browser->get(platformUrl('/login'))->assertOk();

    return $browser->update(PlatformLogin::class, ['data.email' => $email, 'data.password' => $password], 'authenticate')->assertOk();
}

/**
 * The errors of the form a Livewire answer brought back, by field.
 *
 * @param  TestResponse<Response>  $response
 * @return array<string, list<string>>
 */
function formErrors(TestResponse $response): array
{
    return json_decode((string) $response->json('components.0.snapshot'), true)['memo']['errors'];
}

/*
|--------------------------------------------------------------------------
| The panel of the platform does not exist on the host of a company (RF-10)
|--------------------------------------------------------------------------
*/

test('the platform panel answers 404 on the hosts of a and b', function () {
    foreach ([$this->a, $this->b] as $tenant) {
        foreach (['/plataforma', '/plataforma/login', '/plataforma/multi-factor-authentication/set-up'] as $path) {
            $this->get(centralUrl($path))->assertStatus($path === '/plataforma/login' ? 200 : 302);
            $response = $this->get(tenantUrl($tenant, $path))->assertNotFound();

            expect($response->headers->getCookies())->toBe([]);
        }
    }
});

/*
|--------------------------------------------------------------------------
| Nobody enters the other side (RF-34, RF-35, RF-45)
|--------------------------------------------------------------------------
*/

test('a person of a does not enter the platform panel, not even with the same e-mail and password', function () {
    companyPerson($this->a, 'pessoa@example.com');
    companyPerson($this->b, 'pessoa@example.com');

    $browser = new HostBrowser($this);
    $failed = __('filament-panels::auth/pages/login.messages.failed');

    expect(formErrors(tryPlatform($browser, 'pessoa@example.com', 'senha-inventada')))->toBe(['data.email' => [$failed]])
        ->and(auth('platform')->check())->toBeFalse();

    // Somebody of the platform with the same e-mail changes nothing: the password of the company is not theirs.
    platformPerson(attributes: ['email' => 'pessoa@example.com']);

    expect(formErrors(tryPlatform($browser, 'pessoa@example.com', 'senha-inventada')))->toBe(['data.email' => [$failed]])
        ->and(auth('platform')->check())->toBeFalse();

    // In the company the same e-mail and password do enter: they were right.
    expect(tryCompany($browser, $this->a, 'pessoa@example.com', 'senha-inventada')->json('components.0.effects.redirect'))->not->toBeNull();
});

test('the platform person does not enter the panel of a', function () {
    platformPerson(attributes: ['email' => 'dono@example.com', 'password' => 'senha-da-plataforma']);

    $browser = new HostBrowser($this);
    $failed = __('filament-panels::auth/pages/login.messages.failed');

    foreach ([$this->a, $this->b] as $tenant) {
        expect(formErrors(tryCompany($browser, $tenant, 'dono@example.com', 'senha-da-plataforma')))->toBe(['data.email' => [$failed]])
            ->and(auth('web')->check())->toBeFalse();
    }

    companyPerson($this->a, 'dono@example.com', 'outra-senha-inventada');

    expect(formErrors(tryCompany($browser, $this->a, 'dono@example.com', 'senha-da-plataforma')))->toBe(['data.email' => [$failed]])
        ->and(auth('web')->check())->toBeFalse();
});

test('a person of a company is refused by the platform panel even under its guard', function () {
    companyPerson($this->a, 'pessoa@example.com');

    $user = inTenant($this->a, fn (): User => User::query()->firstOrFail());

    expect($user->canAccessPanel(Filament::getPanel('platform')))->toBeFalse()
        ->and($user->canAccessPanel(Filament::getPanel('admin')))->toBeTrue()
        ->and(platformPerson()->canAccessPanel(Filament::getPanel('admin')))->toBeFalse();

    $this->actingAs($user, 'platform')->get(platformUrl())->assertForbidden();
});

/*
|--------------------------------------------------------------------------
| The session of one side is worth nothing on the other (RF-36, RF-37)
|--------------------------------------------------------------------------
*/

test('the platform session is worth nothing on a and the session of a is worth nothing on the central domain', function (string $driver) {
    config(['session.driver' => $driver]);

    $person = platformPerson();
    $idInA = companyPerson($this->a, 'pessoa@example.com');

    $browser = new HostBrowser($this);
    $browser->get(platformUrl('/login'))->assertOk();
    enterPlatform($browser, $person);
    tryCompany($browser, $this->a, 'pessoa@example.com', 'senha-inventada');

    // The cookies of each host, taken by somebody else to the other one.
    $toA = clone $browser;
    $toA->copyCookies(platformUrl(), tenantUrl($this->a));
    $toA->get(tenantUrl($this->a, '/admin/atendimento'))->assertRedirect(tenantUrl($this->a, '/admin/login'));

    expect(auth('web')->check())->toBeFalse()
        ->and(auth('platform')->check())->toBeFalse()
        ->and(session()->get(BindSessionToTenant::SESSION_KEY))->toBe('a');

    $toCentral = clone $browser;
    $toCentral->copyCookies(tenantUrl($this->a), platformUrl());
    $toCentral->get(platformUrl())->assertRedirect(platformUrl('/login'));

    expect(auth('web')->check())->toBeFalse()
        ->and(auth('platform')->check())->toBeFalse()
        ->and(session()->get(BindSessionToTenant::SESSION_KEY))->toBe(BindSessionToTenant::CENTRAL);

    // Each session goes on where it was made.
    $browser->get(platformUrl())->assertOk();

    expect(auth('platform')->id())->toBe($person->id);

    $browser->get(tenantUrl($this->a, '/admin/atendimento'))->assertOk();

    expect(auth('web')->id())->toBe($idInA);

    // The same between the platform and b.
    companyPerson($this->b, 'pessoa@example.com');
    tryCompany($browser, $this->b, 'pessoa@example.com', 'senha-inventada');
    $browser->get(tenantUrl($this->b, '/admin/atendimento'))->assertOk();

    $toB = clone $browser;
    $toB->copyCookies(platformUrl(), tenantUrl($this->b));
    $toB->get(tenantUrl($this->b, '/admin/atendimento'))->assertRedirect(tenantUrl($this->b, '/admin/login'));

    expect(auth('web')->check())->toBeFalse();

    $fromB = clone $browser;
    $fromB->copyCookies(tenantUrl($this->b), platformUrl());
    $fromB->get(platformUrl())->assertRedirect(platformUrl('/login'));

    expect(auth('platform')->check())->toBeFalse();
})->with(['array', 'database']);

test('the same numeric id on both sides inherits no session', function (string $driver) {
    config(['session.driver' => $driver]);

    $idInA = companyPerson($this->a, 'pessoa@example.com');
    $person = platformPerson(attributes: ['id' => $idInA]);

    expect($person->id)->toBe($idInA);

    $onlyPlatform = new HostBrowser($this);
    $onlyPlatform->get(platformUrl('/login'))->assertOk();
    enterPlatform($onlyPlatform, $person);
    $onlyPlatform->copyCookies(platformUrl(), tenantUrl($this->a));
    $onlyPlatform->get(tenantUrl($this->a, '/admin/atendimento'))->assertRedirect(tenantUrl($this->a, '/admin/login'));

    expect(auth('web')->check())->toBeFalse();

    $onlyCompany = new HostBrowser($this);
    tryCompany($onlyCompany, $this->a, 'pessoa@example.com', 'senha-inventada');
    $onlyCompany->get(tenantUrl($this->a, '/admin/atendimento'))->assertOk();
    $onlyCompany->copyCookies(tenantUrl($this->a), platformUrl());
    $onlyCompany->get(platformUrl())->assertRedirect(platformUrl('/login'));

    expect(auth('platform')->check())->toBeFalse();
})->with(['array', 'database']);

/*
|--------------------------------------------------------------------------
| The Livewire updates follow the same separation (RF-12)
|--------------------------------------------------------------------------
*/

test('each Livewire update is refused on the host of the other', function () {
    $person = platformPerson();
    companyPerson($this->a, 'pessoa@example.com');
    companyPerson($this->b, 'pessoa@example.com');
    inTenant($this->a, fn () => Stage::factory()->create(['name' => 'ETAPA DA EMPRESA A']));

    // Signed in on every side: what refuses is the host, not the lack of a session.
    $browser = new HostBrowser($this);
    $browser->get(platformUrl('/login'))->assertOk();
    enterPlatform($browser, $person);
    tryCompany($browser, $this->a, 'pessoa@example.com', 'senha-inventada');
    tryCompany($browser, $this->b, 'pessoa@example.com', 'senha-inventada');

    $browser->get(platformUrl())->assertOk();
    $browser->update(Home::class, origin: rtrim(tenantUrl($this->a), '/'))->assertNotFound();
    $browser->update(Home::class, origin: rtrim(tenantUrl($this->b), '/'))->assertNotFound();
    $browser->update(Home::class)->assertOk();

    $browser->get(tenantUrl($this->a, '/admin/atendimento'))->assertOk()->assertSee('ETAPA DA EMPRESA A');
    $refused = $browser->update(Atendimento::class, origin: rtrim(centralUrl(), '/'))->assertNotFound();

    expect((string) $refused->getContent())->not->toContain('ETAPA DA EMPRESA A')
        ->and(tenant())->toBeNull();

    $browser->update(Atendimento::class)->assertOk();
});

test('no domain is written by hand in this file', function () {
    $source = (string) file_get_contents(__FILE__);

    expect($source)->not->toContain((string) config('tenancy.product_domain'))
        ->not->toMatch('~https?://[a-z0-9]~i');
});
