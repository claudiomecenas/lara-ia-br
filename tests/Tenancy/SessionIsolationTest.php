<?php

use App\Enums\UserRole;
use App\Filament\Auth\Login;
use App\Http\Middleware\BindSessionToTenant;
use App\Models\Stage;
use App\Models\Tenant;
use App\Models\User;
use App\Support\InitialContent;
use App\Support\TenantUrl;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/**
 * Creates a person in the given company, with the given role when there is one, and returns the id.
 * Nobody is signed in: the tests of this file enter through the login form, so the login lives in the session.
 *
 * @param  array<string, mixed>  $attributes
 */
function personAt(Tenant $tenant, array $attributes = [], ?UserRole $role = null): int
{
    return inTenant($tenant, function () use ($attributes, $role): int {
        app(InitialContent::class)->installPermissionsAndRoles();

        $user = User::factory()->create($attributes);

        if ($role !== null) {
            $user->assignRole($role->value);
        }

        return $user->id;
    });
}

/**
 * Opens the login page on the host of the company and sends the form, as the browser of that company would.
 */
function submitLoginAt(Tenant $tenant, string $email, string $password = 'senha-inventada'): Testable
{
    newBrowserRequest();

    test()->get(tenantUrl($tenant, '/admin/login'))->assertOk();

    return Livewire::test(Login::class)
        ->fillForm(['email' => $email, 'password' => $password])
        ->call('authenticate');
}

/**
 * A new request carries only the session: nothing of the person resolved in the request before stays in memory.
 */
function newBrowserRequest(): void
{
    auth()->forgetGuards();
}

/**
 * The key under which the session keeps who is signed in.
 */
function loginSessionKey(): string
{
    return auth()->guard('web')->getName();
}

/*
|--------------------------------------------------------------------------
| The login belongs to the company of the host (RF-14)
|--------------------------------------------------------------------------
*/

test('a person who exists only in one company enters there and is refused in the other with the usual message', function () {
    personAt($this->a, ['email' => 'pessoa@example.com', 'password' => 'senha-inventada'], UserRole::Attendant);

    submitLoginAt($this->b, 'pessoa@example.com')
        ->assertHasFormErrors(['email'])
        ->assertSee(__('filament-panels::auth/pages/login.messages.failed'));

    expect(request()->getHost())->toBe(TenantUrl::host('b'))
        ->and(auth()->check())->toBeFalse()
        ->and(session()->has(loginSessionKey()))->toBeFalse();

    submitLoginAt($this->a, 'pessoa@example.com')->assertHasNoFormErrors();

    expect(request()->getHost())->toBe(TenantUrl::host('a'))
        ->and(auth()->user()?->email)->toBe('pessoa@example.com')
        ->and(session()->get(BindSessionToTenant::SESSION_KEY))->toBe('a');
});

/*
|--------------------------------------------------------------------------
| The session cookie is of the host only (RF-15)
|--------------------------------------------------------------------------
*/

test('the cookies of the login leave without the Domain attribute', function () {
    $cookies = $this->get(tenantUrl($this->a, '/admin/login'))->assertOk()->headers->getCookies();

    $names = array_map(fn ($cookie): string => $cookie->getName(), $cookies);

    expect($names)->toContain((string) config('session.cookie'));

    foreach ($cookies as $cookie) {
        expect($cookie->getDomain())->toBeEmpty()
            ->and((string) $cookie)->not->toMatch('/;\s*domain=/i');
    }
});

test('the session domain is empty by default and in the example environment', function () {
    $example = (string) file_get_contents(base_path('.env.example'));
    $config = (string) file_get_contents(config_path('session.php'));

    expect(config('session.domain'))->toBeEmpty()
        ->and($example)->toMatch('/^SESSION_DOMAIN=$/m')
        ->and($config)->toContain("'domain' => env('SESSION_DOMAIN'),");
});

/*
|--------------------------------------------------------------------------
| The session of one company does not open the other (RF-16)
|--------------------------------------------------------------------------
*/

test('the session of one company presented on the host of the other goes to the login of the other, even with the same id and e-mail', function () {
    $person = ['email' => 'admin@example.com', 'password' => 'senha-inventada'];

    $idInA = personAt($this->a, $person, UserRole::SuperAdmin);
    $idInB = personAt($this->b, $person, UserRole::SuperAdmin);

    inTenant($this->a, fn () => Stage::factory()->create(['name' => 'ETAPA DA EMPRESA A']));
    inTenant($this->b, fn () => Stage::factory()->create(['name' => 'ETAPA DA EMPRESA B']));

    // The same stored password on both sides: nothing but the company tells the two people apart.
    inTenant($this->b, fn () => User::query()->whereKey($idInB)->update([
        'password' => inTenant($this->a, fn () => User::query()->whereKey($idInA)->value('password')),
    ]));

    expect($idInB)->toBe($idInA);

    submitLoginAt($this->a, 'admin@example.com')->assertHasNoFormErrors();

    newBrowserRequest();
    $this->get(tenantUrl($this->a, '/admin/atendimento'))->assertOk()->assertSee('ETAPA DA EMPRESA A');

    expect(session()->get(loginSessionKey()))->toBe($idInA)
        ->and(session()->get(BindSessionToTenant::SESSION_KEY))->toBe('a');

    newBrowserRequest();
    $response = $this->get(tenantUrl($this->b, '/admin/atendimento'));

    $response->assertRedirect(tenantUrl($this->b, '/admin/login'));

    expect((string) $response->getContent())
        ->not->toContain('ETAPA DA EMPRESA A')
        ->not->toContain('ETAPA DA EMPRESA B')
        ->and(auth()->check())->toBeFalse()
        ->and(session()->has(loginSessionKey()))->toBeFalse()
        ->and(session()->get(BindSessionToTenant::SESSION_KEY))->toBe('b');

    newBrowserRequest();
    $this->get(tenantUrl($this->b, '/admin/login'))
        ->assertOk()
        ->assertSeeLivewire(Login::class)
        ->assertDontSee('ETAPA DA EMPRESA A')
        ->assertDontSee('ETAPA DA EMPRESA B');
});

test('a Livewire update with the session of another company does not answer with the data of this one', function () {
    $person = ['email' => 'admin@example.com', 'password' => 'senha-inventada'];

    personAt($this->a, $person, UserRole::SuperAdmin);
    personAt($this->b, $person, UserRole::SuperAdmin);

    inTenant($this->b, fn () => Stage::factory()->create(['name' => 'ETAPA DA EMPRESA B']));

    submitLoginAt($this->b, 'admin@example.com')->assertHasNoFormErrors();

    newBrowserRequest();
    $page = (string) $this->get(tenantUrl($this->b, '/admin/atendimento'))->assertOk()->getContent();

    preg_match('/wire:snapshot="([^"]+)"[^>]*wire:name="App\\\\Filament\\\\Pages\\\\Atendimento"|wire:name="App\\\\Filament\\\\Pages\\\\Atendimento"[^>]*wire:snapshot="([^"]+)"/s', $page, $found);
    $snapshot = html_entity_decode(($found[1] ?? '') !== '' ? $found[1] : ($found[2] ?? ''), ENT_QUOTES);

    expect($snapshot)->not->toBe('');

    $updatePath = route('default-livewire.update', absolute: false);

    // The person signs in on the other company in the same browser: the session now belongs to it.
    submitLoginAt($this->a, 'admin@example.com')->assertHasNoFormErrors();

    newBrowserRequest();
    $response = $this->withHeaders(['X-Livewire' => '1'])->postJson(tenantUrl($this->b, $updatePath), [
        'components' => [[
            'snapshot' => $snapshot,
            'updates' => (object) [],
            'calls' => [['path' => '', 'method' => '$refresh', 'params' => []]],
        ]],
    ]);

    expect($response->getStatusCode())->not->toBe(200)
        ->and((string) $response->getContent())->not->toContain('ETAPA DA EMPRESA B')
        ->and(auth()->check())->toBeFalse();
});

test('after a foreign session is turned away, the login of the company of the host works as usual', function () {
    personAt($this->a, ['email' => 'admin@example.com', 'password' => 'senha-inventada'], UserRole::SuperAdmin);
    personAt($this->b, ['email' => 'admin@example.com', 'password' => 'senha-inventada'], UserRole::SuperAdmin);

    inTenant($this->a, fn () => Stage::factory()->create(['name' => 'ETAPA DA EMPRESA A']));
    inTenant($this->b, fn () => Stage::factory()->create(['name' => 'ETAPA DA EMPRESA B']));

    submitLoginAt($this->a, 'admin@example.com')->assertHasNoFormErrors();

    newBrowserRequest();
    $this->get(tenantUrl($this->b, '/admin/atendimento'))->assertRedirect(tenantUrl($this->b, '/admin/login'));

    submitLoginAt($this->b, 'admin@example.com')->assertHasNoFormErrors();

    newBrowserRequest();
    $this->get(tenantUrl($this->b, '/admin/atendimento'))
        ->assertOk()
        ->assertSee('ETAPA DA EMPRESA B')
        ->assertDontSee('ETAPA DA EMPRESA A');
});

test('a session of the same company keeps the person signed in from one request to the next', function () {
    personAt($this->a, ['email' => 'admin@example.com', 'password' => 'senha-inventada'], UserRole::SuperAdmin);

    submitLoginAt($this->a, 'admin@example.com')->assertHasNoFormErrors();

    foreach (['/admin/atendimento', '/admin/users', '/admin/atendimento'] as $path) {
        newBrowserRequest();
        $this->get(tenantUrl($this->a, $path))->assertOk();
    }

    expect(auth()->user()?->email)->toBe('admin@example.com');
});

/*
|--------------------------------------------------------------------------
| Super Admin is a role inside the company (RF-63)
|--------------------------------------------------------------------------
*/

test('the Super Admin of one company opens nothing in the other', function (string $path) {
    $idInA = personAt($this->a, ['email' => 'admin@example.com', 'password' => 'senha-inventada'], UserRole::SuperAdmin);

    // The other company has somebody under the same id, with no role at all.
    $idInB = personAt($this->b, ['email' => 'outra@example.com', 'password' => 'senha-inventada']);

    expect($idInB)->toBe($idInA);

    submitLoginAt($this->a, 'admin@example.com')->assertHasNoFormErrors();

    newBrowserRequest();
    $this->get(tenantUrl($this->b, $path))->assertRedirect(tenantUrl($this->b, '/admin/login'));

    expect(auth()->check())->toBeFalse()
        ->and(session()->has(loginSessionKey()))->toBeFalse();
})->with([
    '/admin',
    '/admin/atendimento',
    '/admin/users',
    '/admin/roles',
    '/admin/marketing/exportar-emails',
    '/media/1',
]);

/*
|--------------------------------------------------------------------------
| Where the middleware sits
|--------------------------------------------------------------------------
*/

test('the session is bound to the company right after it starts, on the panel and on the web group', function (string $routeName) {
    $route = Route::getRoutes()->getByName($routeName);

    expect($route)->not->toBeNull();

    $middleware = array_values(app('router')->gatherRouteMiddleware($route));
    $start = array_search(StartSession::class, $middleware, true);

    expect($start)->not->toBeFalse()
        ->and($middleware[$start + 1] ?? null)->toBe(BindSessionToTenant::class)
        ->and(array_keys($middleware, BindSessionToTenant::class, true))->toHaveCount(1);
})->with([
    'filament.admin.auth.login',
    'filament.admin.pages.atendimento',
    'filament.platform.auth.login',
    'default-livewire.update',
    'media.show',
    'marketing.export-emails',
]);

test('no domain is written by hand in this file', function () {
    $source = (string) file_get_contents(__FILE__);

    expect($source)->not->toContain((string) config('tenancy.product_domain'))
        ->not->toMatch('~https?://[a-z0-9]~i');
});
