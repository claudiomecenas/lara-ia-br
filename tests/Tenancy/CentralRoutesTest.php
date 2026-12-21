<?php

use App\Http\Middleware\EnsureCentral;
use App\Http\Middleware\EnsureTenant;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Routing\Route as RegisteredRoute;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * The registered routes that start a session, each with its middleware in the order they run.
 *
 * @return array<string, list<string>>
 */
function sessionRoutes(): array
{
    $routes = [];

    /** @var RegisteredRoute $route */
    foreach (Route::getRoutes()->getRoutes() as $route) {
        $middleware = array_values(array_filter(app('router')->gatherRouteMiddleware($route), is_string(...)));

        if (in_array(StartSession::class, $middleware, true)) {
            $routes[implode('|', $route->methods()).' '.$route->uri().' ('.$route->getName().')'] = $middleware;
        }
    }

    return $routes;
}

/*
|--------------------------------------------------------------------------
| The downloads of Filament
|--------------------------------------------------------------------------
*/

test('the downloads of Filament answer 404 on the central domain, without a query outside of the central database', function (string $path) {
    $outside = [];

    DB::listen(function ($query) use (&$outside): void {
        if ($query->connectionName !== config('tenancy.database.central_connection')) {
            $outside[] = $query->sql;
        }
    });

    $response = $this->get(centralUrl($path))->assertNotFound();

    expect(tenant())->toBeNull()
        ->and($outside)->toBe([])
        ->and($response->headers->getCookies())->toBe([]);
})->with(['/filament/exports/1/download', '/filament/imports/1/failed-rows/download']);

test('the download of an export still reaches its controller on the host of a company', function () {
    $path = tenantUrl($this->a, '/filament/exports/1/download');

    // Past the guard of the company, the visitor is refused by the authentication of the route.
    $this->get($path)->assertUnauthorized();

    // The product has no table of exports: the binding hands over an export of nobody, which only the controller refuses.
    Route::bind('export', fn (): Export => new Export);
    tenancy()->initialize($this->a);
    loginAsSuperAdmin();

    $this->get($path)->assertForbidden();

    expect(tenant()?->getTenantKey())->toBe('a');
});

/*
|--------------------------------------------------------------------------
| Every route with a session says where it lives
|--------------------------------------------------------------------------
*/

test('the web group does not decide the company', function () {
    expect(app('router')->getMiddlewareGroups()['web'])->not->toContain(EnsureTenant::class)
        ->not->toContain('tenant');
});

test('every route with a session is guarded by the company or by the central domain, but the Livewire update', function () {
    $routes = sessionRoutes();

    $unguarded = array_keys(array_filter(
        $routes,
        fn (array $middleware): bool => array_intersect([EnsureTenant::class, EnsureCentral::class], $middleware) === [],
    ));

    expect($routes)->not->toBe([])
        ->and($unguarded)->toHaveCount(1)
        ->and($unguarded[0])->toEndWith('(default-livewire.update)');
});

test('the company is checked before the session starts on every route that has both', function () {
    $guarded = array_filter(sessionRoutes(), fn (array $middleware): bool => in_array(EnsureTenant::class, $middleware, true));

    $late = array_keys(array_filter(
        $guarded,
        fn (array $middleware): bool => array_search(EnsureTenant::class, $middleware, true) > array_search(StartSession::class, $middleware, true),
    ));

    expect($guarded)->not->toBe([])
        ->and($late)->toBe([]);
});

test('no domain is written by hand in this file', function () {
    $source = (string) file_get_contents(__FILE__);

    expect($source)->not->toContain((string) config('tenancy.product_domain'))
        ->not->toMatch('~https?://[a-z0-9]~i');
});
