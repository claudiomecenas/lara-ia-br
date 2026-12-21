<?php

use App\Models\Tenant;
use App\Models\WhatsappNumberOwner;
use App\Support\WhatsappNumberRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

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
 * @return list<string>
 */
function migrationNamesIn(string $directory): array
{
    $names = array_map(fn (SplFileInfo $file): string => $file->getFilename(), File::files($directory));

    sort($names);

    return $names;
}

test('the central folder holds only the four central migrations', function () {
    expect(migrationNamesIn(database_path('migrations')))->toBe([
        '0001_01_01_000002_create_jobs_table.php',
        '2026_12_19_000100_create_tenants_table.php',
        '2026_12_19_000200_create_domains_table.php',
        '2026_12_21_000100_create_whatsapp_number_owners_table.php',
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
        ->and(publicTables())->toBe(['domains', 'failed_jobs', 'job_batches', 'jobs', 'migrations', 'tenants', 'whatsapp_number_owners']);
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
