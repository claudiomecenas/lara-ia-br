<?php

namespace Tests\Support;

use App\Support\TenantSettings;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Illuminate\Foundation\Testing\DatabaseTransactionsManager;

/**
 * Runs a test inside the company `principal`, in place of `RefreshDatabase`.
 *
 * The central schema and the company database are built once per run by `TestTenants`. Each test starts the
 * company, opens a transaction on the central connection and on the company one, and at the end rolls both
 * back and ends the company: nothing a test writes reaches the next one, and no database is created per test.
 *
 * Starting the company outside of a request forces the root of the generated URLs to the base of the company, so
 * a relative call (`$this->get('/admin')`) leaves on the host of `principal` and goes through the identification
 * by host like any real request.
 *
 * The AI of the company is on in every test, although a new company is born with it off: what most tests prove is
 * the behaviour with the AI on. A test about the AI off, or about the default, calls `turnAiOff()`.
 *
 * A test about the central database alone calls `tenancy()->end()` in its preparation: the company connection
 * is closed (its transaction is discarded) and the central transaction keeps protecting the test.
 */
trait InTestTenant
{
    protected function setUpInTestTenant(): void
    {
        $tenant = TestTenants::principal();

        /** @var DatabaseManager $database */
        $database = $this->app->make('db');
        $central = (string) config('tenancy.database.central_connection');

        $this->app->instance('db.transactions', $transactions = new DatabaseTransactionsManager([$central, 'tenant']));

        $this->beginTestTransaction($database->connection($central), $transactions);

        tenancy()->initialize($tenant);

        $this->beginTestTransaction($database->connection('tenant'), $transactions);

        TenantSettings::setAiEnabled(true);

        $this->beforeApplicationDestroyed(function () use ($database, $central): void {
            if (tenancy()->initialized && array_key_exists('tenant', $database->getConnections())) {
                $this->rollBackTestTransaction($database->connection('tenant'));
            }

            tenancy()->end();

            $this->rollBackTestTransaction($database->connection($central));
        });
    }

    private function beginTestTransaction(Connection $connection, DatabaseTransactionsManager $transactions): void
    {
        $connection->setTransactionManager($transactions);
        $dispatcher = $connection->getEventDispatcher();

        $connection->unsetEventDispatcher();
        $connection->beginTransaction();
        $connection->setEventDispatcher($dispatcher);
    }

    private function rollBackTestTransaction(Connection $connection): void
    {
        $dispatcher = $connection->getEventDispatcher();

        $connection->unsetEventDispatcher();
        $connection->rollBack(0);
        $connection->setEventDispatcher($dispatcher);
        $connection->disconnect();
    }
}
