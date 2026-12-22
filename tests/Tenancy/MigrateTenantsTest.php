<?php

use App\Console\Commands\MigrateTenants;
use App\Models\Tenant;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\Support\TestTenants;

/*
 * `tenants:migrate` and `migrate` are only ever run here, never in the local environment. The migrations of
 * these tests live in a temporary folder and create one table with a name only the suite uses; the table and
 * its line in the migrations control are removed from the test companies at the end of each test, so the
 * company databases of the run go back to the schema of the application.
 */

const MIGRATE_TEST_TABLE = 'teste_migracao_por_empresa';

const MIGRATE_TEST_MIGRATION = '2099_01_01_000000_create_teste_migracao_por_empresa_table';

/**
 * Writes the test migration in a new temporary folder and hands the folder back. The migration creates the
 * test table and then fails inside the companies listed in `$failsIn`.
 *
 * @param  list<string>  $failsIn
 */
function temporaryCompanyMigration(array $failsIn = []): string
{
    $directory = sys_get_temp_dir().'/migrate-tenants-'.bin2hex(random_bytes(6));

    File::ensureDirectoryExists($directory);

    $table = var_export(MIGRATE_TEST_TABLE, true);
    $failing = var_export($failsIn, true);

    File::put($directory.'/'.MIGRATE_TEST_MIGRATION.'.php', <<<PHP
        <?php

        use Illuminate\Database\Migrations\Migration;
        use Illuminate\Database\Schema\Blueprint;
        use Illuminate\Support\Facades\Schema;

        return new class extends Migration
        {
            public function up(): void
            {
                Schema::create({$table}, function (Blueprint \$table): void {
                    \$table->id();
                });

                if (in_array(tenant()?->getTenantKey(), {$failing}, true)) {
                    throw new RuntimeException('Falha de teste nesta empresa.');
                }
            }
        };
        PHP);

    return $directory;
}

/**
 * Runs `tenants:migrate` over the company migrations of the application plus the given folder.
 *
 * @return array{0: int, 1: string}
 */
function runTenantsMigrate(string $directory): array
{
    $exitCode = Artisan::call('tenants:migrate', [
        '--path' => [database_path('migrations/tenant'), $directory],
        '--realpath' => true,
        '--force' => true,
    ]);

    return [$exitCode, Artisan::output()];
}

/**
 * The base tables of the public schema of the database the default connection is on.
 *
 * @return list<string>
 */
function tablesHere(): array
{
    return DB::table('information_schema.tables')
        ->where('table_schema', 'public')
        ->where('table_type', 'BASE TABLE')
        ->orderBy('table_name')
        ->pluck('table_name')
        ->all();
}

/**
 * Whether the company has the test table and whether it registered the test migration.
 *
 * @return array{table: bool, registered: bool}
 */
function testMigrationIn(Tenant $tenant): array
{
    return inTenant($tenant, fn (): array => [
        'table' => Schema::hasTable(MIGRATE_TEST_TABLE),
        'registered' => DB::table('migrations')->where('migration', MIGRATE_TEST_MIGRATION)->exists(),
    ]);
}

beforeEach(function () {
    $this->principal = TestTenants::principal();
    $this->temporaryDirectories = [];
});

afterEach(function () {
    if (tenancy()->initialized) {
        tenancy()->end();
    }

    TestTenants::guard();

    foreach ([$this->principal, $this->a, $this->b] as $tenant) {
        if (TestTenants::onlyTestDatabases([$tenant->database()->getName()]) === []) {
            throw new RuntimeException('Not a test company database.');
        }

        inTenant($tenant, function (): void {
            Schema::dropIfExists(MIGRATE_TEST_TABLE);
            DB::table('migrations')->where('migration', MIGRATE_TEST_MIGRATION)->delete();
        });
    }

    foreach ($this->temporaryDirectories as $directory) {
        File::deleteDirectory($directory);
    }
});

test('tenants:migrate is the command of the application', function () {
    expect(Artisan::all()['tenants:migrate'])->toBeInstanceOf(MigrateTenants::class);
});

test('migrate on the central database creates no business table', function () {
    $exitCode = Artisan::call('migrate', ['--force' => true]);

    expect($exitCode)->toBe(0)
        ->and(tenant())->toBeNull()
        ->and(DB::scalar('select current_database()'))->toBe(TestTenants::CENTRAL_DATABASE)
        ->and(tablesHere())->toBe(['ai_usages', 'domains', 'failed_jobs', 'job_batches', 'jobs', 'migrations', 'platform_users', 'sessions', 'tenants', 'whatsapp_number_owners'])
        ->and(DB::table('migrations')->where('migration', 'like', '%create_users_table')->exists())->toBeFalse();
});

test('a company that fails is named and the others end migrated', function () {
    // In the order the command follows (a, b, principal), `b` is the second one.
    $this->temporaryDirectories[] = $directory = temporaryCompanyMigration(failsIn: ['b']);

    [$exitCode, $output] = runTenantsMigrate($directory);

    expect($exitCode)->not->toBe(0)
        ->and(tenant())->toBeNull()
        ->and($output)->toContain('Falhou na empresa b:')
        ->and($output)->toContain('Falha de teste nesta empresa.')
        ->and($output)->toContain('Empresas migradas: 2. Empresas com falha: 1.')
        ->and($output)->not->toContain('Falhou na empresa a:')
        ->and($output)->not->toContain('Falhou na empresa principal:')
        ->and(strpos($output, 'Empresa a:'))->toBeLessThan(strpos($output, 'Empresa b:'))
        ->and(strpos($output, 'Empresa b:'))->toBeLessThan(strpos($output, 'Empresa principal:'))
        ->and(testMigrationIn($this->a))->toBe(['table' => true, 'registered' => true])
        ->and(testMigrationIn($this->principal))->toBe(['table' => true, 'registered' => true])
        ->and(testMigrationIn($this->b))->toBe(['table' => false, 'registered' => false]);
});

test('the company that failed is migrated by the next run, once the migration is fixed', function () {
    $this->temporaryDirectories[] = $failing = temporaryCompanyMigration(failsIn: ['b']);
    runTenantsMigrate($failing);

    $this->temporaryDirectories[] = $fixed = temporaryCompanyMigration();
    [$exitCode, $output] = runTenantsMigrate($fixed);

    expect($exitCode)->toBe(0)
        ->and($output)->toContain('Empresas migradas: 3. Empresas com falha: 0.')
        ->and(testMigrationIn($this->b))->toBe(['table' => true, 'registered' => true]);
});

test('after tenants:migrate the companies have the same set of tables, and a company that is not ready is left out', function () {
    Tenant::query()->create(['id' => 'pendente', 'name' => 'Empresa pendente']);

    $this->temporaryDirectories[] = $directory = temporaryCompanyMigration();

    [$exitCode, $output] = runTenantsMigrate($directory);

    $tablesOfA = inTenant($this->a, fn (): array => tablesHere());
    $tablesOfB = inTenant($this->b, fn (): array => tablesHere());

    expect($exitCode)->toBe(0)
        ->and($output)->toContain('Empresas migradas: 3. Empresas com falha: 0.')
        ->and($output)->not->toContain('pendente')
        ->and($tablesOfA)->toBe($tablesOfB)
        ->toContain(MIGRATE_TEST_TABLE, 'users', 'conversations', 'settings')
        ->not->toContain('tenants')
        ->not->toContain('jobs')
        ->and(inTenant($this->principal, fn (): array => tablesHere()))->toBe($tablesOfA)
        ->and(tablesHere())->not->toContain(MIGRATE_TEST_TABLE);
});

test('a company asked by name that does not exist counts as a failure and the ones found still run', function () {
    $this->temporaryDirectories[] = $directory = temporaryCompanyMigration();

    $exitCode = Artisan::call('tenants:migrate', [
        '--tenants' => ['a', 'inexistente'],
        '--path' => [$directory],
        '--realpath' => true,
        '--force' => true,
    ]);

    expect($exitCode)->not->toBe(0)
        ->and(Artisan::output())->toContain('A empresa inexistente não existe ou não está pronta.')
        ->and(testMigrationIn($this->a))->toBe(['table' => true, 'registered' => true])
        ->and(testMigrationIn($this->b))->toBe(['table' => false, 'registered' => false]);
});
