<?php

use App\Models\AiUsage;
use App\Models\PlatformUser;
use App\Models\Tenant;
use App\Models\WhatsappNumberOwner;
use App\Support\Ai\AiUsageMeter;
use App\Support\WhatsappNumberRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * The base tables of the public schema of the database the default connection is on.
 *
 * @return list<string>
 */
function publicTables(): array
{
    return DB::table('information_schema.tables')
        ->where('table_schema', 'public')
        ->where('table_type', 'BASE TABLE')
        ->orderBy('table_name')
        ->pluck('table_name')
        ->all();
}

/**
 * The columns of a table of the public schema of the database the default connection is on, in their order.
 *
 * @return list<array<string, mixed>>
 */
function columnsOf(string $table): array
{
    return DB::table('information_schema.columns')
        ->where('table_schema', 'public')
        ->where('table_name', $table)
        ->orderBy('ordinal_position')
        ->get(['column_name', 'data_type', 'character_maximum_length', 'is_nullable', 'column_default'])
        ->map(fn (stdClass $column): array => (array) $column)
        ->all();
}

/**
 * @return list<string>
 */
function migrationNamesIn(string $directory): array
{
    $names = array_map(fn (SplFileInfo $file): string => $file->getFilename(), File::files($directory));

    sort($names);

    return $names;
}

test('the central folder holds only the eight central migrations', function () {
    expect(migrationNamesIn(database_path('migrations')))->toBe([
        '0001_01_01_000002_create_jobs_table.php',
        '2026_12_19_000100_create_tenants_table.php',
        '2026_12_19_000200_create_domains_table.php',
        '2026_12_21_000100_create_whatsapp_number_owners_table.php',
        '2026_12_22_000100_create_sessions_table.php',
        '2026_12_22_000200_create_platform_users_table.php',
        '2026_12_22_000300_create_ai_usages_table.php',
        '2026_12_22_000400_add_ai_monthly_cap_to_tenants_table.php',
    ]);
});

test('the company folder holds the business migrations and ends with the initial content', function () {
    $files = migrationNamesIn(database_path('migrations/tenant'));

    expect($files)->toContain('0001_01_01_000000_create_users_table.php')
        ->toContain('2026_12_19_100300_create_contacts_table.php')
        ->toContain('2026_12_19_100700_create_conversations_table.php')
        ->toContain('2026_12_19_100800_create_messages_table.php')
        ->not->toContain('0001_01_01_000002_create_jobs_table.php')
        ->and(end($files))->toEndWith('_insert_initial_content.php');
});

test('the central sessions table is the one of the companies: same columns, order, types and indexes', function () {
    $columns = columnsOf('sessions');

    expect(array_column($columns, 'column_name'))->toBe(['id', 'user_id', 'ip_address', 'user_agent', 'payload', 'last_activity'])
        ->and($columns)->toBe(inTenant($this->a, fn (): array => columnsOf('sessions')))
        ->and(Schema::getIndexes('sessions'))->toEqualCanonicalizing(inTenant($this->a, fn (): array => Schema::getIndexes('sessions')));
});

test('no migration creates a cache table', function () {
    $offenders = [];

    foreach (File::allFiles(database_path('migrations')) as $file) {
        if (preg_match('/Schema::create\(\s*[\'"]cache/', $file->getContents()) === 1 || str_contains($file->getFilename(), 'cache')) {
            $offenders[] = $file->getRelativePathname();
        }
    }

    expect($offenders)->toBe([]);
});

test('the central database holds only what belongs to the platform', function () {
    expect(tenant())->toBeNull()
        ->and(DB::scalar('select current_database()'))->toBe('testing')
        ->and(publicTables())->toBe(['ai_usages', 'domains', 'failed_jobs', 'job_batches', 'jobs', 'migrations', 'platform_users', 'sessions', 'tenants', 'whatsapp_number_owners']);
});

test('the central database registers only the central migrations', function () {
    $files = array_map(fn (string $name): string => basename($name, '.php'), migrationNamesIn(database_path('migrations')));

    expect(DB::table('migrations')->orderBy('migration')->pluck('migration')->all())->toBe($files);
});

test('the two companies have the same company tables, none of them central', function () {
    $tablesOfA = inTenant($this->a, fn (): array => publicTables());
    $tablesOfB = inTenant($this->b, fn (): array => publicTables());

    expect($tablesOfA)->toBe($tablesOfB)
        ->toContain('users', 'contacts', 'conversations', 'messages', 'roles', 'permissions', 'sessions', 'migrations')
        ->not->toContain('tenants')
        ->not->toContain('domains')
        ->not->toContain('jobs')
        ->not->toContain('job_batches')
        ->not->toContain('failed_jobs')
        ->not->toContain('whatsapp_number_owners')
        ->not->toContain('platform_users')
        ->not->toContain('ai_usages')
        ->not->toContain('cache')
        ->not->toContain('cache_locks');
});

test('each company registers every company migration', function (string $id) {
    $files = array_map(fn (string $name): string => basename($name, '.php'), migrationNamesIn(database_path('migrations/tenant')));

    $ran = inTenant(
        Tenant::query()->findOrFail($id),
        fn (): array => DB::table('migrations')->orderBy('migration')->pluck('migration')->all(),
    );

    expect($ran)->toBe($files);
})->with(['a', 'b']);

test('a number owner written by one test of this folder', function () {
    inTenant($this->a, fn () => WhatsappNumberRegistry::claim('100000000000001'));

    expect(WhatsappNumberOwner::query()->count())->toBe(1);
});

test('is gone in the next one: the cleaning empties the central table of number owners', function () {
    expect(WhatsappNumberOwner::query()->count())->toBe(0);
});

test('a central session written by one test of this folder', function () {
    DB::table('sessions')->insert(['id' => 'sessao-inventada', 'payload' => '', 'last_activity' => now()->getTimestamp()]);

    expect(DB::table('sessions')->count())->toBe(1)
        ->and(inTenant($this->a, fn (): int => DB::table('sessions')->count()))->toBe(0);
});

test('is gone in the next one: the cleaning empties the central table of sessions', function () {
    expect(DB::table('sessions')->count())->toBe(0);
});

test('a person of the platform written by one test of this folder', function () {
    PlatformUser::factory()->create();

    expect(PlatformUser::query()->count())->toBe(1);
});

test('is gone in the next one: the cleaning empties the central table of people of the platform', function () {
    expect(PlatformUser::query()->count())->toBe(0);
});

test('the AI usage and the cap of a company written by one test of this folder', function () {
    setAiCap($this->a, 50);
    inTenant($this->a, fn () => AiUsageMeter::record(10, 5));

    expect(AiUsage::query()->count())->toBe(1)
        ->and(Tenant::query()->findOrFail('a')->ai_monthly_cap)->toBe(50);
});

test('are gone in the next one: the cleaning empties the usage and puts the cap back to the default', function () {
    expect(AiUsage::query()->count())->toBe(0)
        ->and(Tenant::query()->whereNotNull('ai_monthly_cap')->count())->toBe(0);
});
