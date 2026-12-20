<?php

use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Tests\Support\DropTestTenantDatabases;
use Tests\Support\TestTenants;

/*
 * The guard of the only code that drops databases in a loop. Every refusal is checked with a spy in place of
 * the statement that drops: it must never be reached.
 */

beforeEach(function () {
    TestTenants::principal();

    $this->dropped = [];

    TestTenants::dropDatabasesUsing(function (string $name): void {
        $this->dropped[] = $name;
    });
});

afterEach(function () {
    TestTenants::dropDatabasesUsing(null);

    // What a test broke on purpose goes back, so the cleaning after the test passes the guard again.
    app()->instance('env', 'testing');
    config([
        'database.connections.'.config('tenancy.database.central_connection').'.database' => TestTenants::CENTRAL_DATABASE,
        'tenancy.database.prefix' => TestTenants::PREFIX,
    ]);
});

/**
 * @return array<string, Closure(): void>
 */
function brokenGuardConditions(): array
{
    return [
        'APP_ENV other than testing' => fn () => app()->instance('env', 'local'),
        'central database other than testing' => fn () => config([
            'database.connections.'.config('tenancy.database.central_connection').'.database' => 'outro_banco',
        ]),
        'prefix other than the test one' => fn () => config(['tenancy.database.prefix' => 'empresa_']),
    ];
}

test('the prefix is a constant of the test code and the suite is configured with it', function () {
    $constant = new ReflectionClassConstant(TestTenants::class, 'PREFIX');
    $source = (string) file_get_contents((string) (new ReflectionClass(TestTenants::class))->getFileName());

    expect($constant->getValue())->toBe('teste_empresa_')
        ->and($source)->toContain("public const string PREFIX = 'teste_empresa_';")
        ->and(config('tenancy.database.prefix'))->toBe(TestTenants::PREFIX)
        ->and(TestTenants::PREFIX)->not->toBe('empresa_')
        ->and((string) file_get_contents(base_path('phpunit.xml')))
        ->toContain('<env name="TENANT_DB_PREFIX" value="teste_empresa_"/>');
});

test('the guard passes in the suite', function () {
    TestTenants::guard();

    expect(app()->environment())->toBe('testing')
        ->and(DB::connection(config('tenancy.database.central_connection'))->scalar('select current_database()'))
        ->toBe(TestTenants::CENTRAL_DATABASE);
});

test('the guard refuses', function (Closure $break) {
    $break();

    expect(fn () => TestTenants::guard())->toThrow(RuntimeException::class);
})->with(brokenGuardConditions());

test('nothing is dropped when the guard refuses', function (Closure $break) {
    $before = TestTenants::testDatabases();

    $break();

    expect(fn () => TestTenants::dropTestDatabases())->toThrow(RuntimeException::class)
        ->and(fn () => TestTenants::cleanCentral())->toThrow(RuntimeException::class)
        ->and(fn () => TestTenants::truncate(new Tenant(['id' => TestTenants::PRINCIPAL, 'name' => 'Principal'])))->toThrow(RuntimeException::class)
        ->and($this->dropped)->toBe([])
        ->and($before)->toContain(TestTenants::databaseName(TestTenants::PRINCIPAL))
        ->and(TestTenants::testDatabases())->toBe($before);
})->with(brokenGuardConditions());

test('the cleaning at the end of the run goes through the same guard', function (Closure $break) {
    $before = TestTenants::testDatabases();

    expect(TestTenants::wasArranged())->toBeTrue();

    TestTenants::dropDatabasesUsing(null);
    $break();

    expect(fn () => TestTenants::dropTestDatabases())->toThrow(RuntimeException::class)
        ->and(TestTenants::testDatabases())->toBe($before);
})->with(brokenGuardConditions());

test('the extension that cleans at the end of the run is registered', function () {
    expect((string) file_get_contents(base_path('phpunit.xml')))
        ->toContain('<bootstrap class="'.DropTestTenantDatabases::class.'"/>');
});

test('the selection keeps only the names that start with the test prefix', function () {
    $selected = TestTenants::onlyTestDatabases([
        'teste_empresa_principal',
        'teste_empresa_a',
        'empresa_exemplo',
        'empresa_teste_empresa_x',
        'empresa_',
        'testing',
        'laravel',
        'postgres',
        'template0',
        'teste_empresa_',
        'TESTE_EMPRESA_A',
        'teste_empresa_a"; drop database "laravel',
        ' teste_empresa_a',
        null,
        15,
    ]);

    expect($selected)->toBe(['teste_empresa_principal', 'teste_empresa_a']);
});

test('the databases selected for dropping all carry the test prefix, whatever else exists', function () {
    $all = DB::table('pg_database')->pluck('datname')->all();

    $dropped = TestTenants::dropTestDatabases();

    expect($all)->toContain(TestTenants::CENTRAL_DATABASE)
        ->and($dropped)->toBe($this->dropped)
        ->and($dropped)->toContain(TestTenants::databaseName(TestTenants::PRINCIPAL))
        ->and($dropped)->not->toContain(TestTenants::CENTRAL_DATABASE)
        ->and($dropped)->each->toStartWith(TestTenants::PREFIX)
        ->and(array_values(array_filter($all, fn (string $name): bool => str_starts_with($name, TestTenants::PREFIX))))
        ->toEqualCanonicalizing($dropped);
});

test('the databases kept on request are not dropped', function () {
    $dropped = TestTenants::dropTestDatabases([TestTenants::databaseName(TestTenants::PRINCIPAL)]);

    expect($dropped)->not->toContain(TestTenants::databaseName(TestTenants::PRINCIPAL))
        ->and($this->dropped)->toBe($dropped);
});

test('a company database is created once per run, not per test', function () {
    $oid = fn (): mixed => DB::table('pg_database')
        ->where('datname', TestTenants::databaseName(TestTenants::PRINCIPAL))
        ->value('oid');

    $before = $oid();

    TestTenants::principal();
    TestTenants::principal();

    expect($before)->not->toBeNull()
        ->and($oid())->toBe($before)
        ->and($this->dropped)->toBe([]);
});

test('a leftover of an interrupted run does not stop the arrangement, which refuses before touching it when the guard fails', function () {
    TestTenants::dropDatabasesUsing(null);

    $leftover = TestTenants::PREFIX.'sobra';
    $exists = fn (string $name): bool => DB::table('pg_database')->where('datname', $name)->exists();

    DB::statement('create database "'.$leftover.'"');
    TestTenants::forget();

    app()->instance('env', 'local');

    expect(fn () => TestTenants::principal())->toThrow(RuntimeException::class)
        ->and($exists($leftover))->toBeTrue()
        ->and($exists(TestTenants::databaseName(TestTenants::PRINCIPAL)))->toBeTrue();

    app()->instance('env', 'testing');

    $principal = TestTenants::principal();

    expect($exists($leftover))->toBeFalse()
        ->and($exists(TestTenants::databaseName(TestTenants::PRINCIPAL)))->toBeTrue()
        ->and($principal->isReady())->toBeTrue()
        ->and($principal->database()->getName())->toBe(TestTenants::databaseName(TestTenants::PRINCIPAL))
        ->and(Tenant::query()->pluck('id')->all())->toBe([TestTenants::PRINCIPAL])
        ->and($principal->run(fn (): bool => DB::getSchemaBuilder()->hasTable('contacts')))->toBeTrue();
});
