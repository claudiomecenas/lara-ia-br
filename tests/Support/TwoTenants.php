<?php

namespace Tests\Support;

use App\Models\Tenant;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenancyInitialized;

/**
 * Gives a test of `tests/Tenancy` two companies, `$this->a` and `$this->b`, each with its own database.
 *
 * The companies are created once per run by `TestTenants`. The test starts outside of any company and opens no
 * transaction on the central connection (a test of this folder may create a database, which PostgreSQL
 * refuses inside a transaction). At the end the started company is ended, the tables of every company of the
 * arrangement the test started are emptied (but the ones a test file keeps with `TestTenants::keep()`), and the central database goes back to the arrangement: the rows
 * and the company databases the test created are removed. All of it goes through the guard of `TestTenants`
 * and only reaches databases with the test prefix.
 *
 * With no company started, a relative call leaves on the host of APP_URL, which is no company: requests are
 * made with `tenantUrl($this->a, '/path')` and `centralUrl('/path')`. A request on the host of a company
 * leaves that company started; `inTenant()` goes back to where the test was.
 */
trait TwoTenants
{
    public Tenant $a;

    public Tenant $b;

    /**
     * The companies of the arrangement started during the test: the ones that may hold what it wrote.
     *
     * @var array<string, true>
     */
    private array $startedTestTenants = [];

    protected function setUpTwoTenants(): void
    {
        [$this->a, $this->b] = TestTenants::pair();

        Event::listen(TenancyInitialized::class, function (TenancyInitialized $event): void {
            $this->startedTestTenants[(string) $event->tenancy->tenant?->getTenantKey()] = true;
        });

        $this->beforeApplicationDestroyed(function (): void {
            if (tenancy()->initialized) {
                tenancy()->end();
            }

            TestTenants::cleanCentral();

            foreach (Tenant::query()->whereKey(array_diff(array_keys($this->startedTestTenants), TestTenants::kept()))->get() as $tenant) {
                TestTenants::truncate($tenant);
            }

            $this->startedTestTenants = [];
        });
    }
}
