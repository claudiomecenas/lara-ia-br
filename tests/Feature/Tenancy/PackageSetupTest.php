<?php

use App\Models\Tenant;
use App\Providers\TenancyServiceProvider;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Stancl\Tenancy\Bootstrappers\CacheTenancyBootstrapper;
use Stancl\Tenancy\Bootstrappers\DatabaseTenancyBootstrapper;
use Stancl\Tenancy\Bootstrappers\FilesystemTenancyBootstrapper;
use Stancl\Tenancy\Bootstrappers\QueueTenancyBootstrapper;
use Stancl\Tenancy\Events\TenancyEnded;
use Stancl\Tenancy\Events\TenancyInitialized;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Stancl\Tenancy\Events\TenantSaved;

/*
 * These tests are about the central database and the configuration outside of any company, so each one leaves
 * the test company first: the default connection goes back to the central one.
 */
beforeEach(fn () => tenancy()->end());

/**
 * Loads config/tenancy.php again with the given environment variables (null removes the variable),
 * putting the environment back afterwards.
 *
 * @param  array<string, string|null>  $variables
 * @return array<string, mixed>
 */
function tenancyConfigWith(array $variables): array
{
    $saved = [];

    foreach ($variables as $name => $value) {
        $saved[$name] = [$_ENV[$name] ?? null, $_SERVER[$name] ?? null, getenv($name)];

        unset($_ENV[$name], $_SERVER[$name]);
        putenv($name);

        if ($value !== null) {
            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
            putenv($name.'='.$value);
        }
    }

    try {
        return require config_path('tenancy.php');
    } finally {
        foreach ($saved as $name => [$env, $server, $process]) {
            unset($_ENV[$name], $_SERVER[$name]);
            putenv($name);

            if ($env !== null) {
                $_ENV[$name] = $env;
            }
            if ($server !== null) {
                $_SERVER[$name] = $server;
            }
            if ($process !== false) {
                putenv($name.'='.$process);
            }
        }
    }
}

test('the package is required at ^3.10 and the application provider is registered', function () {
    $composer = json_decode(File::get(base_path('composer.json')), true);

    expect($composer['require']['stancl/tenancy'])->toBe('^3.10')
        ->and(require base_path('bootstrap/providers.php'))->toContain(TenancyServiceProvider::class)
        ->and(app()->getProviders(TenancyServiceProvider::class))->not->toBeEmpty();
});

test('the company model is ours and the database, the cache, the files and the queue follow a started company', function () {
    expect(config('tenancy.tenant_model'))->toBe(Tenant::class)
        ->and(config('tenancy.bootstrappers'))->toBe([DatabaseTenancyBootstrapper::class, CacheTenancyBootstrapper::class, FilesystemTenancyBootstrapper::class, QueueTenancyBootstrapper::class])
        ->and(config('tenancy.database.central_connection'))->toBe(config('database.default'))
        ->and(config('tenancy.migration_parameters.--path'))->toBe([database_path('migrations/tenant')]);
});

test('the package routes are off and no tenant routes file was published', function () {
    expect(config('tenancy.routes'))->toBeFalse()
        ->and(File::exists(base_path('routes/tenant.php')))->toBeFalse();
});

test('the product domain follows PRODUCT_DOMAIN', function () {
    $config = tenancyConfigWith(['PRODUCT_DOMAIN' => 'Produto.Example', 'APP_URL' => 'http://outro.example:8000']);

    expect($config['product_domain'])->toBe('produto.example')
        ->and($config['central_domains'])->toBe(['produto.example']);
});

test('without PRODUCT_DOMAIN the product domain is the host of APP_URL', function (?string $productDomain) {
    $config = tenancyConfigWith(['PRODUCT_DOMAIN' => $productDomain, 'APP_URL' => 'http://outro.example:8000']);

    expect($config['product_domain'])->toBe('outro.example')
        ->and($config['central_domains'])->toBe(['outro.example']);
})->with([
    'variable absent' => [null],
    'variable empty' => [''],
]);

test('the central domains in use are the product domain in use', function () {
    expect(config('tenancy.central_domains'))->toBe([config('tenancy.product_domain')]);
});

test('the database prefix follows TENANT_DB_PREFIX and defaults to empresa_', function () {
    expect(tenancyConfigWith(['TENANT_DB_PREFIX' => null])['database']['prefix'])->toBe('empresa_')
        ->and(tenancyConfigWith(['TENANT_DB_PREFIX' => 'outro_'])['database']['prefix'])->toBe('outro_');
});

test('the database of a company is the prefix plus the subdomain with hyphens turned into underscores', function () {
    $tenant = new Tenant(['id' => 'minha-empresa', 'name' => 'Minha Empresa']);
    $prefix = config('tenancy.database.prefix');

    expect($prefix)->toBeString()->not->toBe('')
        ->and($tenant->databaseName())->toBe($prefix.'minha_empresa')
        ->and($tenant->database()->getName())->toBe($prefix.'minha_empresa');
});

test('a company is ready only once it has a ready date', function () {
    $tenant = new Tenant(['id' => 'acme', 'name' => 'Acme']);

    expect($tenant->isReady())->toBeFalse();

    $tenant->ready_at = now();

    expect($tenant->isReady())->toBeTrue();
});

test('the provider only reacts to a company being started and ended', function () {
    expect(Event::hasListeners(TenancyInitialized::class))->toBeTrue()
        ->and(Event::hasListeners(TenancyEnded::class))->toBeTrue();
});

test('no listener creates, migrates or drops a database when a company row is written', function (string $event) {
    expect(Event::getListeners($event))->toBe([]);
})->with([
    'created' => [TenantCreated::class],
    'saved' => [TenantSaved::class],
    'deleted' => [TenantDeleted::class],
]);
