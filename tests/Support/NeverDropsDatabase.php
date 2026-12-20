<?php

namespace Tests\Support;

use RuntimeException;
use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\TenantDatabaseManagers\PostgreSQLDatabaseManager;

/**
 * Never manages to drop a database: the undoing of a failed creation fails.
 * Set as `tenancy.database.managers.pgsql` by the tests of the creation of a company.
 */
class NeverDropsDatabase extends PostgreSQLDatabaseManager
{
    public function deleteDatabase(TenantWithDatabase $tenant): bool
    {
        throw new RuntimeException('forced failure: drop database');
    }
}
