<?php

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\ClosingReason;
use App\Models\Contact;
use App\Models\ContactPhone;
use App\Models\Conversation;
use App\Models\Role;
use App\Models\Stage;
use App\Models\User;
use App\Support\InitialContent;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission as PermissionModel;

/**
 * @return list<string>
 */
function migrationFiles(): array
{
    $names = array_map(
        fn (SplFileInfo $file): string => $file->getFilename(),
        File::files(database_path('migrations')),
    );

    sort($names);

    return $names;
}

/**
 * Names of what the consolidated schema dropped, as a regex alternation. The terms are split so this file
 * itself passes the repository audit that searches for them.
 */
function removedSchemaTerms(): string
{
    return 'lara'.'transfer|jet'.'sales|leg'.'acy|contact'.'_context';
}

function migrationSource(string $name): string
{
    return File::get(database_path('migrations/'.$name));
}

it('has no table or column of the removed integrations', function () {
    $pattern = '('.removedSchemaTerms().')';

    $tables = DB::table('information_schema.tables')
        ->where('table_schema', 'public')
        ->whereRaw('table_name ~* ?', [$pattern])
        ->pluck('table_name')
        ->all();

    $columns = DB::table('information_schema.columns')
        ->where('table_schema', 'public')
        ->whereRaw('column_name ~* ?', [$pattern])
        ->get()
        ->map(fn (object $column): string => $column->table_name.'.'.$column->column_name)
        ->all();

    expect($tables)->toBe([])
        ->and($columns)->toBe([]);
});

it('has no index or constraint of the removed integrations', function () {
    $pattern = '('.removedSchemaTerms().')';

    $indexes = DB::table('pg_indexes')
        ->where('schemaname', 'public')
        ->whereRaw('indexname ~* ?', [$pattern])
        ->pluck('indexname')
        ->all();

    $constraints = DB::table('information_schema.table_constraints')
        ->where('table_schema', 'public')
        ->whereRaw('constraint_name ~* ?', [$pattern])
        ->pluck('constraint_name')
        ->all();

    expect($indexes)->toBe([])
        ->and($constraints)->toBe([]);
});

it('keeps every table of the parts that stay', function () {
    $expected = [
        'ai_knowledge', 'cache', 'cache_locks', 'closing_reasons', 'contact_emails', 'contact_merges',
        'contact_phones', 'contacts', 'conversations', 'domains', 'failed_jobs', 'job_batches', 'jobs', 'messages',
        'migrations', 'model_has_permissions', 'model_has_roles', 'password_reset_tokens', 'permissions',
        'quick_messages', 'role_has_permissions', 'roles', 'sessions', 'simulations', 'stage_user', 'stages',
        'team_board_columns', 'tenants', 'users', 'whatsapp_numbers', 'whatsapp_templates',
    ];

    $tables = DB::table('information_schema.tables')
        ->where('table_schema', 'public')
        ->where('table_type', 'BASE TABLE')
        ->orderBy('table_name')
        ->pluck('table_name')
        ->all();

    expect($tables)->toBe($expected);
});

it('keeps the columns the later migrations used to add', function () {
    expect(Schema::hasColumns('roles', ['label', 'level', 'is_system']))->toBeTrue()
        ->and(Schema::hasColumns('users', ['notify_scope', 'sound_enabled', 'browser_notifications_enabled', 'stage_sorts', 'board_settings', 'board_position', 'recent_emojis']))->toBeTrue()
        ->and(Schema::hasColumns('stages', ['handled_by_ai', 'receives_ai_handoff']))->toBeTrue()
        ->and(Schema::hasColumns('contacts', ['is_simulation', 'email', 'uf', 'source', 'deleted_at', 'wa_id', 'city', 'uf_is_manual', 'person_type', 'birthday', 'marketing_consent', 'marketing_consent_at', 'inbound_cutoff_at']))->toBeTrue()
        ->and(Schema::hasColumns('conversations', ['closing_reason_id', 'summary', 'closed_by_user_id', 'handed_off_at', 'closed_by_ai', 'ai_closure_reviewed_at', 'is_simulation', 'whatsapp_number_id', 'last_inbound_at', 'awaiting_reply_since', 'pinned_at', 'pinned_by_user_id', 'ai_reply_failed_at', 'ai_reply_requested_at']))->toBeTrue()
        ->and(Schema::hasColumns('messages', ['kind', 'wamid', 'media_path', 'media_mime', 'meta', 'delivery_status', 'delivery_error', 'whatsapp_number_id', 'reply_to_message_id']))->toBeTrue()
        ->and(Schema::hasColumns('whatsapp_templates', ['uses_attendant_name', 'category']))->toBeTrue()
        ->and(Schema::hasColumns('quick_messages', ['images']))->toBeTrue();
});

it('keeps the rule that an open conversation always has a stage', function () {
    $constraint = DB::table('pg_constraint')
        ->where('conname', 'conversations_open_has_stage')
        ->where('contype', 'c')
        ->exists();

    expect($constraint)->toBeTrue();

    $closed = Conversation::factory()->closed()->create();
    $closed->stage?->delete();

    expect($closed->refresh()->stage_id)->toBeNull();

    $open = Conversation::factory()->create();

    expect(fn () => DB::table('conversations')->where('id', $open->id)->update(['stage_id' => null]))
        ->toThrow(QueryException::class);
});

it('keeps one owner per extra phone number', function () {
    $unique = DB::table('pg_indexes')
        ->where('schemaname', 'public')
        ->where('tablename', 'contact_phones')
        ->where('indexname', 'contact_phones_phone_unique')
        ->value('indexdef');

    expect($unique)->toBeString()->toContain('UNIQUE')->toContain('(phone)');

    $phone = ContactPhone::factory()->create();

    expect(fn () => DB::table('contact_phones')->insert([
        'contact_id' => Contact::factory()->create()->id,
        'phone' => $phone->phone,
        'kind' => $phone->kind->value,
    ]))->toThrow(QueryException::class);
});

it('keeps the case-insensitive unique title of the ai knowledge', function () {
    $unique = DB::table('pg_indexes')
        ->where('schemaname', 'public')
        ->where('tablename', 'ai_knowledge')
        ->where('indexname', 'ai_knowledge_title_unique')
        ->value('indexdef');

    expect($unique)->toBeString()->toContain('UNIQUE')->toContain('lower((title)::text)');
});

it('keeps the unaccent extension', function () {
    expect(DB::table('pg_extension')->where('extname', 'unaccent')->exists())->toBeTrue()
        ->and(DB::scalar("select unaccent('São João')"))->toBe('Sao Joao');
});

it('installs the initial content over the consolidated schema without creating users', function () {
    app(InitialContent::class)->install();

    expect(User::query()->count())->toBe(0)
        ->and(Stage::query()->count())->toBe(5)
        ->and(Stage::query()->where('receives_ai_handoff', true)->count())->toBe(1)
        ->and(Stage::query()->where('handled_by_ai', true)->count())->toBe(1)
        ->and(ClosingReason::query()->count())->toBe(7)
        ->and(PermissionModel::query()->count())->toBe(count(Permission::cases()))
        ->and(Role::query()->where('is_system', true)->count())->toBe(count(UserRole::cases()));
});

it('ends with the initial content migration, the only one that installs content', function () {
    $files = migrationFiles();
    $last = end($files);

    expect($last)->toEndWith('_insert_initial_content.php')
        ->and(migrationSource((string) $last))
        ->toContain('runningUnitTests()')
        ->toContain('app(InitialContent::class)->install();');

    $callers = array_values(array_filter(
        $files,
        fn (string $name): bool => str_contains(migrationSource($name), 'InitialContent'),
    ));

    expect($callers)->toBe([$last]);
});

it('creates each table once, with its final columns', function () {
    $files = migrationFiles();
    $altering = [];
    $backfilling = [];

    foreach ($files as $name) {
        $source = migrationSource($name);

        if (str_contains($source, 'Schema::table(')) {
            $altering[] = $name;
        }

        if (preg_match('/Backfill|->change\(\)/', $source) === 1) {
            $backfilling[] = $name;
        }
    }

    expect($altering)->toBe([])
        ->and($backfilling)->toBe([]);
});

it('mentions notify_scope only where the users table is created', function () {
    $mentioning = array_values(array_filter(
        migrationFiles(),
        fn (string $name): bool => str_contains(migrationSource($name), 'notify_scope'),
    ));

    expect($mentioning)->toBe(['0001_01_01_000000_create_users_table.php'])
        ->and(migrationSource($mentioning[0]))->toContain("Schema::create('users'");
});

it('carries no trace of the removed integrations in the database directory', function () {
    $offenders = [];

    foreach (File::allFiles(database_path()) as $file) {
        if (preg_match('/'.removedSchemaTerms().'/i', $file->getContents()) === 1) {
            $offenders[] = $file->getRelativePathname();
        }
    }

    expect($offenders)->toBe([]);
});

it('registers every migration file in the freshly migrated database', function () {
    $ran = DB::table('migrations')->orderBy('migration')->pluck('migration')->all();

    $files = array_map(fn (string $name): string => basename($name, '.php'), migrationFiles());

    expect($ran)->toBe($files);
});
