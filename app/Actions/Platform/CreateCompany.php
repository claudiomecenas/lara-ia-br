<?php

namespace App\Actions\Platform;

use App\Actions\Tenants\CreateTenant;
use App\Actions\Tenants\TenantCreationFailed;
use App\Support\CreatedTenant;
use Illuminate\Support\Facades\Cache;
use LogicException;
use SensitiveParameter;

/**
 * Creates a company from the panel of the platform: one creation at a time per subdomain, around CreateTenant,
 * which does all the work. A second run over a creation still going would take the company for one left not
 * ready and drop its database.
 *
 * `Cache::lock` is off limits inside a company, where it escapes the separation of the cache. Here the lock is of
 * the platform: it is only taken with no company started, and let go through the same object (which keeps the
 * owner and the connection) after going back to the central context, since CreateTenant starts and ends companies.
 */
class CreateCompany
{
    /**
     * Longer than any request that creates a company; past it the lock expires by itself.
     */
    public const int LOCK_SECONDS = 900;

    public function __construct(private readonly CreateTenant $createTenant) {}

    /**
     * @throws CompanyCreationInProgress when the subdomain is being created right now; nothing is changed
     * @throws TenantCreationFailed when a value is refused or a step fails, as CreateTenant threw it
     */
    public function handle(string $name, string $subdomain, string $adminName, #[SensitiveParameter] string $adminEmail): CreatedTenant
    {
        if (tenancy()->initialized) {
            throw new LogicException('A company is only created from the central context.');
        }

        $lock = Cache::lock('platform:create-company:'.$subdomain, self::LOCK_SECONDS);

        if (! $lock->get()) {
            throw new CompanyCreationInProgress;
        }

        try {
            return $this->createTenant->handle($name, $subdomain, $adminName, $adminEmail);
        } finally {
            $this->backToCentral();

            $lock->release();
        }
    }

    /**
     * CreateTenant already goes back by itself; this only covers a creation that broke before doing so.
     */
    private function backToCentral(): void
    {
        if (tenancy()->initialized) {
            tenancy()->end();
        }
    }
}
