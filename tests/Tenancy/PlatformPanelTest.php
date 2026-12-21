<?php

use App\Filament\Platform\Auth\Login;
use App\Filament\Platform\Pages\CreateCompany;
use App\Filament\Platform\Pages\Home;
use App\Filament\Platform\Resources\Companies\CompanyResource;
use App\Http\Middleware\BindSessionToTenant;
use App\Http\Middleware\EnsureCentral;
use App\Http\Middleware\UsePlatformGuard;
use App\Support\TenantUrl;
use Filament\Facades\Filament;
use Illuminate\Database\Query\Builder;
use Illuminate\Routing\Route as RegisteredRoute;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\HostBrowser;

/**
 * The registered routes of the panel of the platform, by name.
 *
 * @return array<string, RegisteredRoute>
 */
function platformRoutes(): array
{
    return array_filter(
        Route::getRoutes()->getRoutesByName(),
        fn (string $name): bool => str_starts_with($name, 'filament.platform.'),
        ARRAY_FILTER_USE_KEY,
    );
}

/**
 * The central table of sessions.
 */
function platformSessionRows(): Builder
{
    return DB::connection((string) config('tenancy.database.central_connection'))->table('sessions');
}

/**
 * What a person reads in the page: no script, no style and no attribute.
 *
 * @param  TestResponse<Response>  $response
 */
function visibleText(TestResponse $response): string
{
    return strip_tags((string) preg_replace('~<(script|style)\b.*?</\1>~is', '', (string) $response->getContent()));
}

/*
|--------------------------------------------------------------------------
| The login (RF-09, RF-16, RF-21, UI-01, UI-07)
|--------------------------------------------------------------------------
*/

test('the login answers on the central domain with the name of the product, no "remember me" and no-store', function () {
    $response = $this->get(platformUrl('/login'))
        ->assertOk()
        ->assertSeeLivewire(Login::class)
        ->assertSee(config('app.name'));

    expect((string) $response->getContent())
        ->not->toContain('data.remember')
        ->not->toContain('type="checkbox"')
        ->not->toContain('/admin')
        ->and(visibleText($response))->not->toMatch('/tenant|inquilino/i')
        ->and((string) $response->headers->get('Cache-Control'))->toContain('no-store')
        ->and(tenant())->toBeNull();

    config(['app.name' => 'Produto Inventado']);

    $this->get(platformUrl('/login'))->assertOk()->assertSee('Produto Inventado');
});

test('the login takes no script and no stylesheet from another domain', function () {
    $html = (string) $this->get(platformUrl('/login'))->assertOk()->getContent();

    preg_match_all('/<script[^>]*\ssrc="([^"]+)"|<link[^>]*\shref="([^"]+)"/i', $html, $found);

    $hosts = array_unique(array_filter(array_map(
        fn (string $url): ?string => parse_url(html_entity_decode($url), PHP_URL_HOST) ?: null,
        array_filter([...$found[1], ...$found[2]]),
    )));

    // What the application serves leaves on the host of the request or on the one of APP_URL.
    expect($found[0])->not->toBe([])
        ->and(array_values(array_diff($hosts, [TenantUrl::productDomain(), parse_url((string) config('app.url'), PHP_URL_HOST)])))->toBe([]);
});

test('the e-mail of the login is taken in any case and with spaces around it', function () {
    platformPerson();

    $browser = new HostBrowser($this);
    $browser->get(platformUrl('/login'))->assertOk();

    $wrong = $browser->update(Login::class, ['data.email' => 'ana@example.com', 'data.password' => 'senha-errada'], 'authenticate');
    $right = $browser->update(Login::class, ['data.email' => ' Ana@Example.COM ', 'data.password' => 'password'], 'authenticate');

    expect((string) $wrong->assertOk()->getContent())->toContain(trim((string) json_encode(__('filament-panels::auth/pages/login.messages.failed')), '"'))
        ->and(json_decode((string) $right->assertOk()->json('components.0.snapshot'), true))
        ->toHaveKey('memo.errors', [])
        ->and(json_decode((string) $right->json('components.0.snapshot'), true)['data']['userUndertakingMultiFactorAuthentication'])->not->toBeNull();
});

/*
|--------------------------------------------------------------------------
| Only the central domain (RF-10, CT-04)
|--------------------------------------------------------------------------
*/

test('every page of the panel answers 404 on the host of a company, opening no session', function (string $company) {
    config(['session.driver' => 'database']);

    $tenant = $this->{$company};
    $pages = array_filter(platformRoutes(), fn (RegisteredRoute $route): bool => in_array('GET', $route->methods(), true));

    expect(array_map(fn (RegisteredRoute $route): string => $route->uri(), $pages))->toContain('plataforma', 'plataforma/login');

    foreach ($pages as $route) {
        $response = $this->get(tenantUrl($tenant, $route->uri()))->assertNotFound();

        expect($response->headers->getCookies())->toBe([]);
    }

    expect(inTenant($tenant, fn (): int => DB::table('sessions')->count()))->toBe(0)
        ->and(platformSessionRows()->count())->toBe(0);
})->with(['a', 'b']);

test('every route of the panel checks the host and picks the guard before the session starts', function () {
    foreach (platformRoutes() as $name => $route) {
        $middleware = array_values(app('router')->gatherRouteMiddleware($route));
        $start = array_search(StartSession::class, $middleware, true);

        expect(array_search(EnsureCentral::class, $middleware, true))->toBeLessThan($start, $name)
            ->and(array_search(UsePlatformGuard::class, $middleware, true))->toBeLessThan($start, $name)
            ->and($middleware[$start + 1])->toBe(BindSessionToTenant::class);
    }
});

/*
|--------------------------------------------------------------------------
| What a visitor reaches, and what does not exist (RF-16, RF-17)
|--------------------------------------------------------------------------
*/

test('a visitor is taken to the login of the platform on the central domain', function (string $path) {
    $response = $this->get(platformUrl($path))->assertRedirect(platformUrl('/login'));

    expect((string) $response->headers->get('Location'))->not->toContain('/admin/login');
})->with(['start' => '', 'companies' => '/empresas']);

test('there is no sign up, no password recovery, no profile and no e-mail verification', function () {
    $panel = Filament::getPanel('platform');

    expect(array_filter(
        array_keys(platformRoutes()),
        fn (string $name): bool => preg_match('/register|password-reset|profile|email/', $name) === 1,
    ))->toBe([])
        ->and($panel->hasPasswordReset())->toBeFalse()
        ->and($panel->hasRegistration())->toBeFalse()
        ->and($panel->hasProfile())->toBeFalse()
        ->and(array_values($panel->getPages()))->toBe([CreateCompany::class, Home::class])
        ->and(array_values($panel->getResources()))->toBe([CompanyResource::class]);
});

test('the start page greets the person, out of the menu and with no-store', function () {
    signInToPlatform(platformPerson());

    $response = $this->get(platformUrl())->assertOk()->assertSee(config('app.name'))->assertSee('empresa');

    expect((string) $response->headers->get('Cache-Control'))->toContain('no-store')
        ->and(visibleText($response))->not->toMatch('/tenant|inquilino/i')
        ->and(Home::shouldRegisterNavigation())->toBeFalse();
});

/*
|--------------------------------------------------------------------------
| The session lives in the central database (RF-13)
|--------------------------------------------------------------------------
*/

test('the session of the platform is one central row of the person, in a cookie of the host only', function () {
    config(['session.driver' => 'database']);

    $person = platformPerson();
    $browser = new HostBrowser($this);
    $browser->get(platformUrl('/login'))->assertOk();
    $response = enterPlatform($browser, $person);

    $session = collect($response->headers->getCookies())->first(fn ($cookie): bool => $cookie->getName() === config('session.cookie'));

    // From the very answer of the login, before any other page is opened.
    expect(platformSessionRows()->whereNotNull('user_id')->pluck('user_id')->all())->toBe([$person->id])
        ->and($session?->getDomain())->toBeEmpty()
        ->and((string) $session)->not->toMatch('/;\s*domain=/i');

    $browser->get(platformUrl())->assertOk();

    expect(platformSessionRows()->where('user_id', $person->id)->count())->toBe(1)
        ->and(inTenant($this->a, fn (): int => DB::table('sessions')->count()))->toBe(0)
        ->and(inTenant($this->b, fn (): int => DB::table('sessions')->count()))->toBe(0);
});

test('no domain is written by hand in this file', function () {
    $source = (string) file_get_contents(__FILE__);

    expect($source)->not->toContain((string) config('tenancy.product_domain'))
        ->not->toMatch('~https?://[a-z0-9]~i');
});
