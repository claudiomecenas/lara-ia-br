<?php

use App\Models\Tenant;
use Stancl\Tenancy\Bootstrappers\DatabaseTenancyBootstrapper;
use Stancl\Tenancy\Bootstrappers\FilesystemTenancyBootstrapper;
use Stancl\Tenancy\Database\Models\Domain;
use Stancl\Tenancy\TenantDatabaseManagers\PostgreSQLDatabaseManager;

$configuredDomain = env('PRODUCT_DOMAIN');
$appUrlHost = parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST);

$productDomain = is_string($configuredDomain) && trim($configuredDomain) !== ''
    ? trim($configuredDomain)
    : (is_string($appUrlHost) && $appUrlHost !== '' ? $appUrlHost : 'localhost');

$productDomain = strtolower($productDomain);

return [

    /*
    |--------------------------------------------------------------------------
    | Company
    |--------------------------------------------------------------------------
    |
    | One company is one row of the central "tenants" table, with its own database and its own subdomain.
    | The id is the subdomain itself, so no id generator is bound.
    |
    */

    'tenant_model' => Tenant::class,

    'id_generator' => null,

    'domain_model' => Domain::class,

    /*
    |--------------------------------------------------------------------------
    | Product domain
    |--------------------------------------------------------------------------
    |
    | The domain the product answers on. Each company lives at "subdomain.product-domain"; the bare domain
    | is the central one, with no panel. Without PRODUCT_DOMAIN the host of APP_URL is used. Code, routes,
    | views and tests read it from here and never write it by hand.
    |
    */

    'product_domain' => $productDomain,

    'central_domains' => [
        $productDomain,
    ],

    /*
    |--------------------------------------------------------------------------
    | Reserved subdomains
    |--------------------------------------------------------------------------
    |
    | Subdomains no company may take.
    |
    */

    'reserved_subdomains' => [
        'www',
        'app',
        'admin',
        'api',
        'suporte',
        'painel',
    ],

    /*
    |--------------------------------------------------------------------------
    | Bootstrappers
    |--------------------------------------------------------------------------
    |
    | What follows the company once it is started: the database and the files.
    |
    */

    'bootstrappers' => [
        DatabaseTenancyBootstrapper::class,
        FilesystemTenancyBootstrapper::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Databases
    |--------------------------------------------------------------------------
    |
    | The central connection is the default one. A company database is named prefix + subdomain, with
    | every "-" turned into "_" (see App\Models\Tenant::databaseName()).
    |
    */

    'database' => [
        'central_connection' => env('DB_CONNECTION', 'sqlite'),

        'template_tenant_connection' => null,

        'prefix' => env('TENANT_DB_PREFIX', 'empresa_'),
        'suffix' => '',

        'managers' => [
            'pgsql' => PostgreSQLDatabaseManager::class,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Files
    |--------------------------------------------------------------------------
    |
    | Each company gets its own root on the disks below: the root of the disk (for "s3", the folder named
    | after the product, see config/filesystems.php) followed by suffix_base and the id of the company. No
    | root is overridden and none is written by hand. storage_path() and asset() stay the application's:
    | logs, compiled views and the build are shared, and the package's asset route is off.
    |
    | Livewire keeps temporary uploads on the default disk (FILESYSTEM_DISK), which has to be one of these.
    |
    */

    'filesystem' => [
        'suffix_base' => 'empresas/',

        'disks' => [
            's3',
            'local',
        ],

        'root_override' => [],

        'suffix_storage_path' => false,

        'asset_helper_tenancy' => false,
    ],

    'features' => [],

    /*
    |--------------------------------------------------------------------------
    | Package routes
    |--------------------------------------------------------------------------
    |
    | The package's own routes (tenant assets) stay off: files are served by the application's routes.
    |
    */

    'routes' => false,

    /*
    |--------------------------------------------------------------------------
    | Company migrations
    |--------------------------------------------------------------------------
    |
    | Parameters of tenants:migrate. The central migrations stay in database/migrations.
    |
    */

    'migration_parameters' => [
        '--force' => true,
        '--path' => [database_path('migrations/tenant')],
        '--realpath' => true,
    ],

    'seeder_parameters' => [
        '--class' => 'DatabaseSeeder',
    ],

];
