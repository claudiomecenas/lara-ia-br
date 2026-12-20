<?php

use App\Actions\Tenants\CreateTenant;
use App\Actions\Tenants\TenantCreationFailed;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\ClosingReason;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Stage;
use App\Models\Tenant;
use App\Models\User;
use App\Support\CreatedTenant;
use App\Support\InitialContent;
use App\Support\TenantSettings;
use App\Support\TenantUrl;
use Illuminate\Database\Events\MigrationEnded;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission as PermissionModel;
use Stancl\Tenancy\TenantDatabaseManagers\PostgreSQLDatabaseManager;
use Tests\Support\FailsAfterCreatingDatabase;
use Tests\Support\NeverDropsDatabase;
use Tests\Support\TestTenants;

/*
 * These tests create company databases on purpose: that is the behavior under proof. Every database they
 * create has the test prefix and is dropped at the end of each test by the arrangement (`TwoTenants`).
 */

function createdCompanyDatabaseExists(string $subdomain): bool
{
    return DB::table('pg_database')->where('datname', TestTenants::databaseName($subdomain))->exists();
}

function createCompany(string $subdomain = 'nova', string $email = 'primeira@example.com'): CreatedTenant
{
    return app(CreateTenant::class)->handle('Empresa Nova', $subdomain, 'Primeira Pessoa', $email);
}

/**
 * Makes the given creation step fail, each one through what the step really uses.
 */
function forceFailureAt(string $step): void
{
    match ($step) {
        CreateTenant::STEP_DATABASE => config(['tenancy.database.managers.pgsql' => FailsAfterCreatingDatabase::class]),
        CreateTenant::STEP_MIGRATIONS => Event::listen(MigrationEnded::class, fn () => throw new RuntimeException('forced failure: migrations')),
        CreateTenant::STEP_CONTENT => app()->bind(InitialContent::class, fn () => throw new RuntimeException('forced failure: content')),
        CreateTenant::STEP_SETTINGS => Setting::created(fn () => throw new RuntimeException('forced failure: settings')),
        CreateTenant::STEP_FIRST_USER => User::created(fn () => throw new RuntimeException('forced failure: first user')),
        default => throw new InvalidArgumentException("No forced failure for the step [{$step}]."),
    };
}

test('a created company is ready, with the default content and one Super Admin', function () {
    $created = createCompany();

    $tenant = Tenant::query()->findOrFail('nova');

    expect($tenant->isReady())->toBeTrue()
        ->and($tenant->name)->toBe('Empresa Nova')
        ->and($tenant->domains()->pluck('domain')->all())->toBe([TenantUrl::host('nova')])
        ->and(createdCompanyDatabaseExists('nova'))->toBeTrue()
        ->and($created->subdomain)->toBe('nova')
        ->and($created->url)->toBe(TenantUrl::base($tenant))
        ->and($created->adminEmail)->toBe('primeira@example.com')
        ->and(strlen($created->password))->toBeGreaterThanOrEqual(20)
        ->and(strlen($created->integrationSecret))->toBeGreaterThanOrEqual(40);

    $inside = inTenant($tenant, fn (): array => [
        'stages' => Stage::query()->orderBy('position')->pluck('name')->all(),
        'ai_stages' => Stage::query()->where('handled_by_ai', true)->count(),
        'handoff_stages' => Stage::query()->where('receives_ai_handoff', true)->count(),
        'closing_reasons' => ClosingReason::query()->count(),
        'permissions' => PermissionModel::query()->orderBy('name')->pluck('name')->all(),
        'roles' => Role::query()->where('is_system', true)->orderBy('name')->pluck('name')->all(),
        'users' => User::query()->count(),
        'user' => User::query()->firstOrFail()->only(['name', 'email']),
        'is_super_admin' => User::query()->firstOrFail()->hasRole(UserRole::SuperAdmin->value),
        'role_names' => User::query()->firstOrFail()->getRoleNames()->all(),
        'stored_password' => (string) DB::connection('tenant')->table('users')->value('password'),
        'stored_secret' => (string) Setting::query()->where('key', TenantSettings::INTEGRATION_SECRET)->value('value'),
        'secret' => TenantSettings::integrationSecret(),
        'stored_timezone' => Setting::query()->where('key', TenantSettings::DISPLAY_TIMEZONE)->value('value'),
    ]);

    $permissions = array_map(fn (Permission $permission): string => $permission->value, Permission::cases());
    $roles = array_map(fn (UserRole $role): string => $role->value, UserRole::cases());
    sort($permissions);
    sort($roles);

    expect($inside['stages'])->toBe(['SDR', 'ATENDIMENTO', 'FOLLOW UP', 'LOGISTICA', 'POS-VENDA'])
        ->and($inside['ai_stages'])->toBe(1)
        ->and($inside['handoff_stages'])->toBe(1)
        ->and($inside['closing_reasons'])->toBe(7)
        ->and($inside['permissions'])->toBe($permissions)
        ->and($inside['roles'])->toBe($roles)
        ->and($inside['users'])->toBe(1)
        ->and($inside['user'])->toBe(['name' => 'Primeira Pessoa', 'email' => 'primeira@example.com'])
        ->and($inside['is_super_admin'])->toBeTrue()
        ->and($inside['role_names'])->toBe([UserRole::SuperAdmin->value])
        ->and($inside['stored_timezone'])->toBe('America/Sao_Paulo');

    // The password exists only as a hash and the secret only encrypted.
    expect($inside['stored_password'])->not->toBe($created->password)
        ->and(Hash::check($created->password, $inside['stored_password']))->toBeTrue()
        ->and($inside['stored_secret'])->not->toContain($created->integrationSecret)
        ->and($inside['secret'])->toBe($created->integrationSecret);

    $this->get(tenantUrl($tenant, '/admin/login'))->assertOk();
});

test('the generated password is kept out of the stack trace of a failure', function () {
    $password = new ReflectionParameter([CreateTenant::class, 'createFirstUser'], 'password');

    expect($password->getAttributes(SensitiveParameter::class))->toHaveCount(1);
});

test('a failure at any step leaves no row, no domain and no database', function (string $step) {
    Exceptions::fake();
    forceFailureAt($step);

    try {
        createCompany();
        $this->fail('The creation should have failed.');
    } catch (TenantCreationFailed $failure) {
        expect($failure->step)->toBe($step)
            ->and($failure->state)->toBe('desfeita')
            ->and($failure->isRefusal())->toBeFalse()
            ->and($failure->getMessage())->toContain($step)->toContain('desfeita');
    }

    Exceptions::assertReported(RuntimeException::class);

    expect(Tenant::query()->whereKey('nova')->exists())->toBeFalse()
        ->and(DB::table('domains')->where('domain', TenantUrl::host('nova'))->exists())->toBeFalse()
        ->and(createdCompanyDatabaseExists('nova'))->toBeFalse()
        ->and(tenancy()->initialized)->toBeFalse();

    $this->get(tenantUrl(new Tenant(['id' => 'nova']), '/admin/login'))->assertNotFound();
})->with([
    'create the database' => CreateTenant::STEP_DATABASE,
    'migrations' => CreateTenant::STEP_MIGRATIONS,
    'default content' => CreateTenant::STEP_CONTENT,
    'initial configurations' => CreateTenant::STEP_SETTINGS,
    'first person' => CreateTenant::STEP_FIRST_USER,
]);

test('when the undoing fails the company stays not ready and answers nowhere', function () {
    Exceptions::fake();
    config(['tenancy.database.managers.pgsql' => NeverDropsDatabase::class]);
    Event::listen(MigrationEnded::class, fn () => throw new RuntimeException('forced failure: migrations'));

    try {
        createCompany();
        $this->fail('The creation should have failed.');
    } catch (TenantCreationFailed $failure) {
        expect($failure->step)->toBe(CreateTenant::STEP_MIGRATIONS)
            ->and($failure->state)->toBe('não pronta')
            ->and($failure->getMessage())->toContain('não pronta');
    }

    $tenant = Tenant::query()->findOrFail('nova');

    expect($tenant->ready_at)->toBeNull()
        ->and(Tenant::query()->ready()->whereKey('nova')->exists())->toBeFalse()
        ->and(createdCompanyDatabaseExists('nova'))->toBeTrue();

    // Nobody signs in: every path of the subdomain is a 404, the login page included.
    foreach (['/', '/admin', '/admin/login', '/admin/atendimento'] as $path) {
        $this->get(tenantUrl($tenant, $path))->assertNotFound();
    }
});

test('a new run over a company that is not ready creates it again from nothing', function () {
    Exceptions::fake();
    config(['tenancy.database.managers.pgsql' => NeverDropsDatabase::class]);

    $failing = true;
    User::created(function () use (&$failing): void {
        if ($failing) {
            throw new RuntimeException('forced failure: first user');
        }
    });

    expect(fn () => createCompany(email: 'anterior@example.com'))->toThrow(TenantCreationFailed::class);

    $leftover = Tenant::query()->findOrFail('nova');

    expect($leftover->ready_at)->toBeNull()
        ->and(inTenant($leftover, fn (): array => User::query()->pluck('email')->all()))->toBe(['anterior@example.com']);

    $failing = false;
    config(['tenancy.database.managers.pgsql' => PostgreSQLDatabaseManager::class]);

    $created = createCompany(email: 'primeira@example.com');

    $tenant = Tenant::query()->findOrFail('nova');

    expect($tenant->isReady())->toBeTrue()
        ->and($tenant->domains()->count())->toBe(1)
        ->and($created->adminEmail)->toBe('primeira@example.com')
        ->and(inTenant($tenant, fn (): array => User::query()->pluck('email')->all()))->toBe(['primeira@example.com'])
        ->and(inTenant($tenant, fn (): int => Setting::query()->count()))->toBe(2)
        ->and(inTenant($tenant, fn (): ?string => TenantSettings::integrationSecret()))->toBe($created->integrationSecret);

    $this->get(tenantUrl($tenant, '/admin/login'))->assertOk();
});

test('a database that already exists with no company is refused and left untouched', function () {
    $database = TestTenants::databaseName('legado');

    DB::statement('create database "'.$database.'"');

    config(['database.connections.legado' => array_merge(
        (array) config('database.connections.'.config('tenancy.database.central_connection')),
        ['database' => $database],
    )]);

    DB::connection('legado')->statement('create table lembrancas (texto varchar(50))');
    DB::connection('legado')->table('lembrancas')->insert(['texto' => 'de antes']);
    DB::purge('legado');

    try {
        createCompany('legado');
        $this->fail('The creation should have been refused.');
    } catch (TenantCreationFailed $failure) {
        expect($failure->isRefusal())->toBeTrue()
            ->and($failure->database)->toBe($database)
            ->and($failure->getMessage())->toContain($database);
    }

    expect(Tenant::query()->whereKey('legado')->exists())->toBeFalse()
        ->and(DB::table('domains')->where('domain', TenantUrl::host('legado'))->exists())->toBeFalse()
        ->and(createdCompanyDatabaseExists('legado'))->toBeTrue()
        ->and(DB::connection('legado')->table('lembrancas')->pluck('texto')->all())->toBe(['de antes']);

    DB::purge('legado');
});

test('a refused value creates nothing and names the field', function (array $arguments, string $field) {
    try {
        app(CreateTenant::class)->handle(...$arguments);
        $this->fail('The creation should have been refused.');
    } catch (TenantCreationFailed $failure) {
        expect($failure->isRefusal())->toBeTrue()
            ->and($failure->field)->toBe($field)
            ->and($failure->getMessage())->toContain($field);
    }

    expect(Tenant::query()->pluck('id')->all())->toEqualCanonicalizing(TestTenants::ids())
        ->and(TestTenants::testDatabases())->toHaveCount(3);
})->with([
    'empty company name' => [[' ', 'nova', 'Primeira Pessoa', 'primeira@example.com'], CreateTenant::FIELD_NAME],
    'invalid subdomain' => [['Empresa Nova', 'Nova_Empresa', 'Primeira Pessoa', 'primeira@example.com'], CreateTenant::FIELD_SUBDOMAIN],
    'reserved subdomain' => [['Empresa Nova', 'painel', 'Primeira Pessoa', 'primeira@example.com'], CreateTenant::FIELD_SUBDOMAIN],
    'subdomain of a ready company' => [['Empresa Nova', TestTenants::PRINCIPAL, 'Primeira Pessoa', 'primeira@example.com'], CreateTenant::FIELD_SUBDOMAIN],
    'empty person name' => [['Empresa Nova', 'nova', '', 'primeira@example.com'], CreateTenant::FIELD_ADMIN_NAME],
    'invalid e-mail' => [['Empresa Nova', 'nova', 'Primeira Pessoa', 'primeira-arroba-example.com'], CreateTenant::FIELD_ADMIN_EMAIL],
]);
