<?php

namespace App\Providers;

use App\Models\Tenant;
use App\Support\TenantUrl;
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
 * Which company a request belongs to is decided by App\Http\Middleware\IdentifyTenantByHost.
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

        $this->followTenantInGeneratedUrls();
    }

    /**
     * Inside an HTTP request the URL generator already follows the requested host. Outside of one (worker,
     * schedule, command, test suite) there is no host: the root is forced to the base of the started company
     * and given back when the company ends, so links in e-mails and logs point to the company.
     */
    private function followTenantInGeneratedUrls(): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        Event::listen(TenancyInitialized::class, function (TenancyInitialized $event): void {
            $tenant = $event->tenancy->tenant;

            if ($tenant instanceof Tenant) {
                TenantUrl::forceAsRoot($tenant);
            }
        });

        Event::listen(TenancyEnded::class, function (): void {
            TenantUrl::releaseRoot();
        });
    }
}
