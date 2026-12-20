<?php

namespace App\Providers;

use App\Console\Commands\MigrateTenants;
use App\Console\RefusedTenantCommand;
use App\Models\Tenant;
use App\Support\LocalTime;
use App\Support\Realtime;
use App\Support\TenantSettings;
use App\Support\TenantUrl;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Spatie\Permission\PermissionRegistrar;
use Stancl\Tenancy\Commands\Migrate;
use Stancl\Tenancy\Commands\MigrateFresh;
use Stancl\Tenancy\Commands\Rollback;
use Stancl\Tenancy\Commands\Run;
use Stancl\Tenancy\Commands\Seed;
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
    /**
     * Commands of the package that wipe, roll back or seed every company at once, or run anything in every
     * company (ready or not) and stop at the first failure. They stay registered under their names, but refuse.
     *
     * @var array<string, class-string>
     */
    public const array REFUSED_PACKAGE_COMMANDS = [
        'tenants:migrate-fresh' => MigrateFresh::class,
        'tenants:rollback' => Rollback::class,
        'tenants:seed' => Seed::class,
        'tenants:run' => Run::class,
    ];

    /**
     * `tenants:migrate` is the application's version: the package registers its command by this class name,
     * so whoever asks for it gets ours, which goes on to the next company when one fails. This provider is
     * registered after the package's one, so this binding is the one that stays.
     */
    public function register(): void
    {
        $this->app->singleton(Migrate::class, fn ($app): MigrateTenants => new MigrateTenants($app['migrator'], $app['events']));

        foreach (self::REFUSED_PACKAGE_COMMANDS as $name => $class) {
            $this->app->singleton($class, fn (): RefusedTenantCommand => new RefusedTenantCommand($name));
        }
    }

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

        $this->followTenantInPermissionCache();
        $this->followTenantInDisplayTimezone();
        $this->followTenantInGeneratedUrls();
        $this->followTenantInRealtime();
    }

    /**
     * Real-time changes wait for the commit in one object per request or job. A command that goes through
     * the companies is one process: what an undone transaction left waiting in a company is dropped when a
     * company starts or ends, so it never leaves on the channel of the next one.
     */
    private function followTenantInRealtime(): void
    {
        Event::listen(TenancyInitialized::class, fn () => Realtime::reset());
        Event::listen(TenancyEnded::class, fn () => Realtime::reset());
    }

    /**
     * The permission registrar is one object per process: it keeps the permissions in memory and stores them
     * in the cache under one key, through a store it resolved by itself (not tagged by company). Each company
     * gets its own key, and what is in memory is dropped whenever a company is started or ended, so the
     * permissions and roles of one company never answer for another, in the same process or through Redis.
     * Outside of a company the configured key is back. Who may do what is still decided by the policies.
     */
    private function followTenantInPermissionCache(): void
    {
        Event::listen(TenancyInitialized::class, function (TenancyInitialized $event): void {
            $tenant = $event->tenancy->tenant;

            if ($tenant instanceof Tenant) {
                $this->usePermissionCacheKey(self::permissionCacheKey($tenant->id));
            }
        });

        Event::listen(TenancyEnded::class, function (): void {
            $this->usePermissionCacheKey((string) config('permission.cache.key'));
        });
    }

    /**
     * The key the permissions of the given company are cached under.
     */
    public static function permissionCacheKey(string $tenantKey): string
    {
        return config('permission.cache.key').'.tenant.'.$tenantKey;
    }

    private function usePermissionCacheKey(string $key): void
    {
        $registrar = $this->app->make(PermissionRegistrar::class);

        $registrar->cacheKey = $key;
        $registrar->clearPermissionsCollection();
    }

    /**
     * Dates on screen follow the display timezone of the started company; storage stays in UTC. Filament
     * (tables, entries, pickers) asks for the timezone when it formats a date, so nothing is read from the
     * company database just for starting it, and nothing of one company is left for the next one started in
     * the same process. Outside of a company the default timezone is back. What was read is dropped at the end
     * of each request, so every request reads the timezone once, whatever ran before it in the process.
     */
    private function followTenantInDisplayTimezone(): void
    {
        FilamentTimezone::set(TenantSettings::DEFAULT_DISPLAY_TIMEZONE);

        Event::listen(TenancyInitialized::class, function (): void {
            LocalTime::forgetTimezone();
            FilamentTimezone::set(fn (): string => LocalTime::timezone());
        });

        Event::listen(TenancyEnded::class, function (): void {
            LocalTime::forgetTimezone();
            FilamentTimezone::set(TenantSettings::DEFAULT_DISPLAY_TIMEZONE);
        });

        Event::listen(RequestHandled::class, fn () => LocalTime::forgetTimezone());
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
