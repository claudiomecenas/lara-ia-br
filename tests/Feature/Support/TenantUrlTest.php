<?php

use App\Filament\Pages\Atendimento;
use App\Models\Tenant;
use App\Support\TenantUrl;
use Symfony\Component\Finder\Finder;
use Tests\Support\TestTenants;

test('the host of a company is the subdomain under the product domain', function () {
    expect(TenantUrl::host('acme'))->toBe('acme.'.config('tenancy.product_domain'));
});

test('changing the product domain changes the host', function () {
    config(['tenancy.product_domain' => 'primeiro.example']);
    $before = TenantUrl::host('acme');

    config(['tenancy.product_domain' => 'segundo.example']);

    expect($before)->toBe('acme.primeiro.example')
        ->and(TenantUrl::host('acme'))->toBe('acme.segundo.example')
        ->and(TenantUrl::productDomain())->toBe('segundo.example');
});

test('with localhost as the product domain the host is the subdomain dot localhost', function () {
    config(['tenancy.product_domain' => 'localhost', 'app.url' => 'http://localhost']);

    $tenant = new Tenant(['id' => 'exemplo', 'name' => 'Exemplo']);

    expect(TenantUrl::host('exemplo'))->toBe('exemplo.localhost')
        ->and(TenantUrl::base($tenant))->toBe('http://exemplo.localhost');
});

test('the base carries the scheme and the port of APP_URL', function () {
    config(['tenancy.product_domain' => 'produto.example', 'app.url' => 'http://localhost:8000']);

    $tenant = new Tenant(['id' => 'minha-empresa', 'name' => 'Minha Empresa']);

    expect(TenantUrl::base($tenant))->toBe('http://minha-empresa.produto.example:8000');
});

test('the base follows https and leaves the default port out', function () {
    config(['tenancy.product_domain' => 'produto.example', 'app.url' => 'https://produto.example/']);

    expect(TenantUrl::base(new Tenant(['id' => 'acme', 'name' => 'Acme'])))->toBe('https://acme.produto.example');
});

test('the base takes the host from the product domain, never from APP_URL', function () {
    config(['tenancy.product_domain' => 'produto.example', 'app.url' => 'http://outro.example:8000']);

    expect(TenantUrl::base(new Tenant(['id' => 'acme', 'name' => 'Acme'])))->toBe('http://acme.produto.example:8000');
});

test('without a company given or started there is no base to build', function () {
    tenancy()->end();

    expect(fn () => TenantUrl::base())->toThrow(RuntimeException::class);
});

test('the central base is the bare product domain with the scheme and the port of APP_URL', function () {
    config(['tenancy.product_domain' => 'produto.example', 'app.url' => 'http://localhost:8000']);

    expect(TenantUrl::central())->toBe('http://produto.example:8000');
});

test('inside a company, outside of a request, every generated URL starts with the base of the company', function () {
    $base = TenantUrl::base();

    expect($base)->toBe(TenantUrl::base(TestTenants::principal()))
        ->and(url('/x'))->toBe($base.'/x')
        ->and(Atendimento::getUrl())->toStartWith($base.'/admin/')
        ->and(route('filament.admin.auth.login'))->toStartWith($base.'/')
        ->and(route('media.show', ['message' => 1]))->toBe($base.'/media/1');
});

test('the forced root carries the scheme and the port of APP_URL', function () {
    $tenant = TestTenants::principal();
    tenancy()->end();

    config(['app.url' => 'https://localhost:8443']);
    tenancy()->initialize($tenant);

    $base = 'https://'.TenantUrl::host($tenant->id).':8443';

    expect(TenantUrl::base())->toBe($base)
        ->and(url('/x'))->toBe($base.'/x')
        ->and(Atendimento::getUrl())->toStartWith($base.'/admin/');
});

test('once the company ends, the generated URLs go back to the root of APP_URL', function () {
    $inside = url('/x');

    tenancy()->end();

    $appUrl = rtrim((string) config('app.url'), '/');

    expect($inside)->toStartWith(TenantUrl::base(TestTenants::principal()))
        ->and(url('/x'))->toBe($appUrl.'/x')
        ->and(Atendimento::getUrl())->toStartWith($appUrl.'/admin/');
});

test('the relative requests of the suite leave on the host of the company', function () {
    $this->get('/admin/login')->assertOk();

    expect(request()->getHost())->toBe(TenantUrl::host(TestTenants::PRINCIPAL))
        ->and(tenant()?->getTenantKey())->toBe(TestTenants::PRINCIPAL);
});

test('no product domain is written by hand in the application code', function () {
    $offenders = [];
    $pattern = '/[a-z0-9-]+\.(?:com\.br|com|app|io|net|dev|test)\b/i';

    foreach (Finder::create()->files()->in([app_path('Support'), app_path('Models'), app_path('Providers')])->name(['Subdomain.php', 'TenantUrl.php', 'Tenant.php', 'TenancyServiceProvider.php']) as $file) {
        if (preg_match($pattern, $file->getContents()) === 1) {
            $offenders[] = $file->getRelativePathname();
        }
    }

    expect($offenders)->toBe([])
        ->and(file_get_contents(config_path('tenancy.php')))->not->toMatch($pattern);
});
