<?php

namespace App\Providers;

use App\Models\Tenant;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\DatabaseConfig;
use Stancl\Tenancy\Events\TenancyEnded;
use Stancl\Tenancy\Events\TenancyInitialized;
use Stancl\Tenancy\Listeners\BootstrapTenancy;
use Stancl\Tenancy\Listeners\RevertToCentralContext;

/**
 * Wires the companies package. It only reacts to a company being started and ended: nothing here creates,
 * migrates or drops a database when a company row is written (creation is orchestrated step by step).
 */
class TenancyServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        DatabaseConfig::generateDatabaseNamesUsing(function (TenantWithDatabase $tenant): string {
            if ($tenant instanceof Tenant) {
                return $tenant->databaseName();
            }

            return config('tenancy.database.prefix').$tenant->getTenantKey().config('tenancy.database.suffix');
        });

        Event::listen(TenancyInitialized::class, BootstrapTenancy::class);
        Event::listen(TenancyEnded::class, RevertToCentralContext::class);
    }
}
