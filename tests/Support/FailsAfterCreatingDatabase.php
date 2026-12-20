<?php

namespace Tests\Support;

use RuntimeException;
use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\TenantDatabaseManagers\PostgreSQLDatabaseManager;

/**
 * Creates the database and then fails, as a server that dies right after CREATE DATABASE.
 * Set as `tenancy.database.managers.pgsql` by the tests of the creation of a company.
 */
class FailsAfterCreatingDatabase extends PostgreSQLDatabaseManager
{
    public function createDatabase(TenantWithDatabase $tenant): bool
    {
        parent::createDatabase($tenant);

        throw new RuntimeException('forced failure: create database');
    }
}
