<?php

use App\Models\Tenant;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Stancl\Tenancy\Database\Models\Domain;

/*
 * These tests are about the central database and the configuration outside of any company, so each one leaves
 * the test company first: the default connection goes back to the central one.
 */
beforeEach(fn () => tenancy()->end());

test('the two central migrations exist in the central folder', function () {
    expect(File::exists(database_path('migrations/2026_12_19_000100_create_tenants_table.php')))->toBeTrue()
        ->and(File::exists(database_path('migrations/2026_12_19_000200_create_domains_table.php')))->toBeTrue();
});

test('the companies table has the expected columns, keyed by a text id', function () {
    expect(Schema::getColumnListing('tenants'))
        ->toEqualCanonicalizing(['id', 'name', 'ready_at', 'ai_monthly_cap', 'data', 'created_at', 'updated_at'])
        ->and(Schema::getColumnType('tenants', 'id'))->toBe('varchar')
        ->and(Schema::getColumnType('tenants', 'data'))->toBe('json');

    $columns = collect(Schema::getColumns('tenants'))->keyBy('name');

    expect($columns['name']['nullable'])->toBeFalse()
        ->and($columns['ready_at']['nullable'])->toBeTrue()
        ->and($columns['ai_monthly_cap']['nullable'])->toBeTrue()
        ->and($columns['data']['nullable'])->toBeTrue();

    $primary = collect(Schema::getIndexes('tenants'))->firstWhere('primary', true);

    expect($primary['columns'] ?? null)->toBe(['id']);
});

test('the domains table has a unique domain and a foreign key to the company', function () {
    expect(Schema::getColumnListing('domains'))
        ->toEqualCanonicalizing(['id', 'domain', 'tenant_id', 'created_at', 'updated_at']);

    $unique = collect(Schema::getIndexes('domains'))
        ->first(fn (array $index): bool => $index['unique'] && $index['columns'] === ['domain']);

    expect($unique)->not->toBeNull();

    $foreign = collect(Schema::getForeignKeys('domains'))
        ->first(fn (array $key): bool => $key['columns'] === ['tenant_id']);

    expect($foreign)->not->toBeNull()
        ->and($foreign['foreign_table'])->toBe('tenants')
        ->and($foreign['foreign_columns'])->toBe(['id']);
});

test('creating a company with a domain writes the two rows and creates no database', function () {
    $tenant = Tenant::query()->create(['id' => 'sem-banco', 'name' => 'Empresa Sem Banco']);
    $tenant->createDomain('sem-banco.'.config('tenancy.product_domain'));

    $row = DB::table('tenants')->where('id', 'sem-banco')->first();

    expect($row)->not->toBeNull()
        ->and($row->name)->toBe('Empresa Sem Banco')
        ->and($row->ready_at)->toBeNull()
        ->and(DB::table('domains')->where('tenant_id', 'sem-banco')->pluck('domain')->all())
        ->toBe(['sem-banco.'.config('tenancy.product_domain')])
        ->and($tenant->domains()->count())->toBe(1);

    $database = $tenant->database()->getName();

    expect($database)->toEndWith('sem_banco')
        ->and(DB::table('pg_database')->where('datname', $database)->exists())->toBeFalse();
});

test('a company row needs an id, and the same domain cannot belong to two companies', function () {
    expect(fn () => DB::transaction(fn () => Tenant::query()->create(['name' => 'Sem Subdomínio'])))
        ->toThrow(QueryException::class);

    $first = Tenant::query()->create(['id' => 'primeira', 'name' => 'Primeira']);
    $second = Tenant::query()->create(['id' => 'segunda', 'name' => 'Segunda']);
    $host = 'primeira.'.config('tenancy.product_domain');

    $first->createDomain($host);

    expect(fn () => DB::transaction(fn () => DB::table('domains')->insert(['domain' => $host, 'tenant_id' => $second->id])))
        ->toThrow(QueryException::class)
        ->and(Domain::query()->where('domain', $host)->count())->toBe(1);
});

test('the ready scope and isReady follow the ready date', function () {
    Tenant::query()->create(['id' => 'pronta', 'name' => 'Pronta', 'ready_at' => now()]);
    Tenant::query()->create(['id' => 'pendente', 'name' => 'Pendente']);

    expect(Tenant::query()->ready()->whereKey(['pronta', 'pendente'])->pluck('id')->all())->toBe(['pronta'])
        ->and(Tenant::query()->findOrFail('pronta')->isReady())->toBeTrue()
        ->and(Tenant::query()->findOrFail('pendente')->isReady())->toBeFalse();
});

test('what is not a column of the companies table goes into the data column', function () {
    $tenant = Tenant::query()->create(['id' => 'com-dados', 'name' => 'Com Dados']);
    $tenant->setInternal('db_name', 'qualquer');
    $tenant->save();

    $row = DB::table('tenants')->where('id', 'com-dados')->first();

    expect(json_decode((string) $row->data, true))->toBe(['tenancy_db_name' => 'qualquer'])
        ->and($row->name)->toBe('Com Dados')
        ->and($row->created_at)->not->toBeNull()
        ->and($row->updated_at)->not->toBeNull();
});

test('the database queue, its batches and its failures are pinned to the central connection', function () {
    $central = config('tenancy.database.central_connection');

    expect($central)->toBeString()->not->toBe('')
        ->and($central)->toBe(config('database.default'))
        ->and(config('queue.connections.database.connection'))->toBe($central)
        ->and(config('queue.batching.database'))->toBe($central)
        ->and(config('queue.failed.database'))->toBe($central);
});
