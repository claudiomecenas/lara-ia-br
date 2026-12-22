<?php

namespace Tests\Support;

use App\Models\Tenant;
use App\Support\TenantUrl;
use Closure;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The companies the suite runs in, built once per run.
 *
 * `principal` is the company every test of `tests/Feature` runs inside; `a` and `b` are created on demand for the
 * tests of `tests/Tenancy`, which need two companies. Each one has its own database, named with a prefix that
 * only the suite uses.
 *
 * This is the only code of the repository that drops databases in a loop. Everything that drops, truncates or
 * recreates goes through `guard()` first, and a database is only ever touched when its name starts with `PREFIX`.
 */
final class TestTenants
{
    /**
     * The prefix of every company database of the suite. It is a constant of the test code on purpose: it is
     * compared with the configured prefix, never read from it.
     */
    public const string PREFIX = 'teste_empresa_';

    /**
     * The only central database the suite may recreate.
     */
    public const string CENTRAL_DATABASE = 'testing';

    public const string PRINCIPAL = 'principal';

    /**
     * The two companies of the isolation tests.
     *
     * @var list<string>
     */
    public const array PAIR = ['a', 'b'];

    private static bool $arranged = false;

    /**
     * The companies this run already created, with their databases migrated.
     *
     * @var list<string>
     */
    private static array $created = [];

    /**
     * Companies a test file created and wants to keep from one test to the next (the example companies of
     * the seeder, built once per file). The cleaning between tests leaves their rows and databases alone.
     *
     * @var list<string>
     */
    private static array $kept = [];

    /**
     * Replaces the statement that drops one database (the guard tests spy on it).
     *
     * @var (Closure(string): void)|null
     */
    private static ?Closure $dropper = null;

    /**
     * The company the suite of `tests/Feature` runs in. The first call of the run builds the whole arrangement.
     */
    public static function principal(): Tenant
    {
        self::arrange();

        return self::find(self::PRINCIPAL);
    }

    /**
     * The companies `a` and `b`, created on the first call of the run.
     *
     * @return array{0: Tenant, 1: Tenant}
     */
    public static function pair(): array
    {
        self::arrange();

        foreach (self::PAIR as $id) {
            if (! in_array($id, self::$created, true)) {
                self::create($id);
            }
        }

        return [self::find(self::PAIR[0]), self::find(self::PAIR[1])];
    }

    /**
     * The ids of the companies of the arrangement: the rows and databases the cleaning between tests keeps.
     *
     * @return list<string>
     */
    public static function ids(): array
    {
        return [self::PRINCIPAL, ...self::PAIR];
    }

    /**
     * Keeps the given companies, created by the test file itself, until `release()`. Their databases have the
     * test prefix like every other of the suite, so the end of the run still drops them.
     */
    public static function keep(string ...$ids): void
    {
        self::$kept = array_values(array_unique([...self::$kept, ...$ids]));
    }

    /**
     * Hands the kept companies back to the cleaning: the next one removes them.
     */
    public static function release(): void
    {
        self::$kept = [];
    }

    /**
     * @return list<string>
     */
    public static function kept(): array
    {
        return self::$kept;
    }

    /**
     * Once per run: guard, drop what an interrupted run left behind, recreate the central schema in the
     * `testing` database and create the company `principal`.
     */
    public static function arrange(): void
    {
        if (self::$arranged) {
            return;
        }

        self::guard();
        self::refuseInsideTransaction();

        self::dropTestDatabases();

        Artisan::call('migrate:fresh', ['--database' => self::centralConnectionName(), '--force' => true]);
        app(Kernel::class)->setArtisan(null);

        self::$created = [];
        self::create(self::PRINCIPAL);

        self::$arranged = true;
    }

    /**
     * Makes the next call rebuild the arrangement, as a new run would.
     */
    public static function forget(): void
    {
        self::$arranged = false;
        self::$created = [];
        self::$kept = [];
    }

    public static function wasArranged(): bool
    {
        return self::$arranged;
    }

    /**
     * Refuses everything unless the three conditions hold: the environment is `testing`, the central database
     * is `testing` (configured and actually connected) and the configured prefix is the test one.
     * Nothing is dropped, truncated or recreated before this passes.
     *
     * @throws RuntimeException
     */
    public static function guard(): void
    {
        if (! app()->environment('testing')) {
            throw new RuntimeException('The test companies are only arranged or cleaned with APP_ENV=testing.');
        }

        $central = self::centralConnectionName();

        if (config("database.connections.{$central}.database") !== self::CENTRAL_DATABASE) {
            throw new RuntimeException('The test companies are only arranged or cleaned when the central database is "'.self::CENTRAL_DATABASE.'".');
        }

        if (config('tenancy.database.prefix') !== self::PREFIX) {
            throw new RuntimeException('The test companies are only arranged or cleaned when the database prefix is "'.self::PREFIX.'".');
        }

        if (self::central()->scalar('select current_database()') !== self::CENTRAL_DATABASE) {
            throw new RuntimeException('The central connection is not on the "'.self::CENTRAL_DATABASE.'" database.');
        }
    }

    /**
     * Out of the given database names, the ones the suite may drop: only those starting with the test prefix.
     *
     * @param  iterable<mixed>  $names
     * @return list<string>
     */
    public static function onlyTestDatabases(iterable $names): array
    {
        $selected = [];

        foreach ($names as $name) {
            if (is_string($name) && preg_match('/\A'.preg_quote(self::PREFIX, '/').'[a-z0-9_]+\z/', $name) === 1) {
                $selected[] = $name;
            }
        }

        return $selected;
    }

    /**
     * The existing databases the suite may drop.
     *
     * @return list<string>
     */
    public static function testDatabases(): array
    {
        return self::onlyTestDatabases(self::central()->table('pg_database')->orderBy('datname')->pluck('datname'));
    }

    /**
     * Drops every database with the test prefix, except the given ones. Guarded.
     *
     * @param  list<string>  $except
     * @return list<string> the names dropped
     *
     * @throws RuntimeException when the guard refuses; nothing is dropped then
     */
    public static function dropTestDatabases(array $except = []): array
    {
        self::guard();

        $dropped = [];

        foreach (array_diff(self::testDatabases(), $except) as $name) {
            self::drop($name);
            $dropped[] = $name;
        }

        return $dropped;
    }

    /**
     * @param  (Closure(string): void)|null  $dropper  null puts the real statement back
     */
    public static function dropDatabasesUsing(?Closure $dropper): void
    {
        self::$dropper = $dropper;
    }

    /**
     * The name of the database of a company of the suite.
     */
    public static function databaseName(string $id): string
    {
        return self::PREFIX.str_replace('-', '_', $id);
    }

    /**
     * Empties every table of a company database (all but the migrations control). Guarded, and only in a
     * database with the test prefix.
     */
    public static function truncate(Tenant $tenant): void
    {
        self::guard();

        $database = (string) $tenant->database()->getName();

        if (self::onlyTestDatabases([$database]) === []) {
            throw new RuntimeException("The database [{$database}] is not a test company database.");
        }

        $tenant->run(function () use ($database): void {
            $connection = DB::connection('tenant');

            if ($connection->scalar('select current_database()') !== $database) {
                throw new RuntimeException("The company connection is not on the database [{$database}].");
            }

            $tables = $connection->table('pg_tables')
                ->where('schemaname', 'public')
                ->where('tablename', '!=', 'migrations')
                ->pluck('tablename')
                ->all();

            if ($tables === []) {
                return;
            }

            $probes = array_map(
                fn (string $table): string => "select '{$table}' as name where exists (select 1 from \"{$table}\")",
                $tables,
            );

            $filled = array_map(
                fn (object $row): string => '"'.$row->name.'"',
                $connection->select(implode(' union all ', $probes)),
            );

            if ($filled !== []) {
                $connection->statement('truncate table '.implode(', ', $filled).' restart identity cascade');
            }
        });
    }

    /**
     * Puts the central database back as the arrangement left it: only the companies of the arrangement (and
     * the ones a test file asked to keep), each with its own domain and ready, no queued job, no owner of a
     * WhatsApp number, no session of the central domain, no person of the platform, no AI usage, no
     * cap of its own, and no company database
     * besides theirs. Guarded.
     */
    public static function cleanCentral(): void
    {
        self::guard();

        $central = self::central();
        $ids = [...self::ids(), ...self::$kept];
        $hosts = array_map(fn (string $id): string => TenantUrl::host($id), $ids);

        $central->table('domains')->whereNotIn('domain', $hosts)->delete();
        $central->table('tenants')->whereNotIn('id', $ids)->delete();
        $central->table('tenants')->whereNull('ready_at')->update(['ready_at' => now()]);
        $central->table('tenants')->whereNotNull('ai_monthly_cap')->update(['ai_monthly_cap' => null]);

        foreach (['jobs', 'job_batches', 'failed_jobs', 'whatsapp_number_owners', 'sessions', 'platform_users', 'ai_usages'] as $table) {
            if ($central->table($table)->exists()) {
                $central->table($table)->delete();
            }
        }

        self::dropTestDatabases(array_map(fn (string $id): string => self::databaseName($id), $ids));
    }

    /**
     * Creates one company of the arrangement: the row, its domain, its database and the company schema.
     * `CREATE DATABASE` runs outside any transaction (PostgreSQL refuses it inside one).
     */
    private static function create(string $id): void
    {
        self::guard();
        self::refuseInsideTransaction();

        if (! in_array($id, self::ids(), true)) {
            throw new RuntimeException("[{$id}] is not a company of the test arrangement.");
        }

        if (tenancy()->initialized) {
            tenancy()->end();
        }

        $tenant = Tenant::query()->create(['id' => $id, 'name' => 'Empresa de teste '.$id]);
        $tenant->createDomain(TenantUrl::host($id));

        if ($tenant->database()->getName() !== self::databaseName($id)) {
            throw new RuntimeException("The company [{$id}] would not use a test database.");
        }

        $tenant->database()->manager()->createDatabase($tenant);

        $tenant->run(function (): void {
            Artisan::call('migrate', [
                '--database' => 'tenant',
                '--path' => [database_path('migrations/tenant')],
                '--realpath' => true,
                '--force' => true,
            ]);
        });

        app(Kernel::class)->setArtisan(null);

        $tenant->ready_at = now();
        $tenant->save();

        self::$created[] = $id;
    }

    private static function find(string $id): Tenant
    {
        return Tenant::query()->findOrFail($id);
    }

    private static function drop(string $name): void
    {
        if (self::onlyTestDatabases([$name]) === []) {
            throw new RuntimeException("The database [{$name}] is not a test company database.");
        }

        if (self::$dropper !== null) {
            (self::$dropper)($name);

            return;
        }

        self::central()->statement('drop database if exists "'.$name.'" with (force)');
    }

    private static function refuseInsideTransaction(): void
    {
        if (self::central()->transactionLevel() > 0) {
            throw new RuntimeException('The test companies are created outside of a transaction: PostgreSQL refuses CREATE DATABASE inside one.');
        }
    }

    private static function centralConnectionName(): string
    {
        return (string) config('tenancy.database.central_connection');
    }

    private static function central(): Connection
    {
        return DB::connection(self::centralConnectionName());
    }
}
