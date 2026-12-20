<?php

use App\Enums\UserRole;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Support\InitialContent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission as PermissionModel;
use Tests\Support\TestTenants;

/**
 * The name of the database the default connection is on right now.
 */
function currentDatabase(): string
{
    return (string) DB::scalar('select current_database()');
}

/**
 * Writes one record of the given kind in the started company.
 */
function createIsolatedRecord(string $kind): void
{
    match ($kind) {
        'contact' => Contact::factory()->create(),
        'conversation' => Conversation::factory()->create(),
        'message' => Message::factory()->create(),
        'user' => User::factory()->create(['email' => 'pessoa@example.com']),
        'role' => Role::query()->create(['name' => 'vendas', 'guard_name' => 'web', 'label' => 'Vendas', 'level' => 10, 'is_system' => false]),
    };
}

test('a record written in one company exists only there', function (string $kind, string $table) {
    inTenant($this->a, fn () => createIsolatedRecord($kind));

    $count = fn (): int => DB::table($table)->count();

    expect(inTenant($this->a, $count))->toBe(1)
        ->and(inTenant($this->b, $count))->toBe(0)
        ->and(tenant())->toBeNull()
        ->and(Schema::hasTable($table))->toBeFalse()
        ->and(Schema::connection(config('tenancy.database.central_connection'))->hasTable($table))->toBeFalse();
})->with([
    'contact' => ['contact', 'contacts'],
    'conversation' => ['conversation', 'conversations'],
    'message' => ['message', 'messages'],
    'user' => ['user', 'users'],
    'role' => ['role', 'roles'],
]);

test('a record written in one company is not found by the models of the other', function () {
    $ids = inTenant($this->a, function (): array {
        $message = Message::factory()->create();
        $user = User::factory()->create(['email' => 'pessoa@example.com']);

        return [
            'contact' => $message->conversation->contact_id,
            'conversation' => $message->conversation_id,
            'message' => $message->id,
            'user' => $user->id,
        ];
    });

    $found = fn (): array => [
        'contact' => Contact::query()->whereKey($ids['contact'])->exists(),
        'conversation' => Conversation::query()->whereKey($ids['conversation'])->exists(),
        'message' => Message::query()->whereKey($ids['message'])->exists(),
        'user' => User::query()->where('email', 'pessoa@example.com')->exists(),
    ];

    expect(inTenant($this->a, $found))->toBe(['contact' => true, 'conversation' => true, 'message' => true, 'user' => true])
        ->and(inTenant($this->b, $found))->toBe(['contact' => false, 'conversation' => false, 'message' => false, 'user' => false]);
});

test('the two companies and the central database are three different databases', function () {
    $central = currentDatabase();
    $ofA = inTenant($this->a, fn (): string => currentDatabase());
    $ofB = inTenant($this->b, fn (): string => currentDatabase());

    expect($central)->toBe(TestTenants::CENTRAL_DATABASE)
        ->and($ofA)->toBe($this->a->database()->getName())
        ->and($ofB)->toBe($this->b->database()->getName())
        ->and(array_unique([$central, $ofA, $ofB]))->toHaveCount(3)
        ->and($ofA)->toStartWith(TestTenants::PREFIX)
        ->and($ofB)->toStartWith(TestTenants::PREFIX)
        ->and(currentDatabase())->toBe($central);
});

test('the roles and permissions installed in one company do not exist in the other', function () {
    inTenant($this->a, function (): void {
        app(InitialContent::class)->installPermissionsAndRoles();

        User::factory()->create(['email' => 'admin@example.com'])->assignRole(UserRole::SuperAdmin->value);
    });

    $counts = fn (): array => [
        'roles' => Role::query()->count(),
        'permissions' => PermissionModel::query()->count(),
        'role_has_permissions' => DB::table('role_has_permissions')->count(),
        'model_has_roles' => DB::table('model_has_roles')->count(),
        'super_admins' => User::query()->whereHas('roles', fn ($query) => $query->where('name', UserRole::SuperAdmin->value))->count(),
    ];

    $inA = inTenant($this->a, $counts);

    expect($inA['roles'])->toBe(count(UserRole::cases()))
        ->and($inA['permissions'])->toBeGreaterThan(0)
        ->and($inA['role_has_permissions'])->toBeGreaterThan(0)
        ->and($inA['model_has_roles'])->toBe(1)
        ->and($inA['super_admins'])->toBe(1)
        ->and(inTenant($this->b, $counts))->toBe([
            'roles' => 0, 'permissions' => 0, 'role_has_permissions' => 0, 'model_has_roles' => 0, 'super_admins' => 0,
        ]);
});

test('there is no table of users, roles or permissions in the central database', function () {
    $central = Schema::connection(config('tenancy.database.central_connection'));

    expect($central->hasTable('users'))->toBeFalse()
        ->and($central->hasTable('roles'))->toBeFalse()
        ->and($central->hasTable('permissions'))->toBeFalse()
        ->and($central->hasTable('sessions'))->toBeFalse();
});

test('a test of this folder starts outside of any company, with the two companies ready', function () {
    expect(tenant())->toBeNull()
        ->and($this->a)->toBeInstanceOf(Tenant::class)
        ->and($this->a->id)->toBe('a')
        ->and($this->b->id)->toBe('b')
        ->and($this->a->isReady())->toBeTrue()
        ->and($this->b->isReady())->toBeTrue()
        ->and($this->a->domains()->pluck('domain')->all())->toBe(['a.'.config('tenancy.product_domain')])
        ->and(tenantUrl($this->b, 'admin/login'))->toBe(tenantUrl($this->b, '/admin/login'))
        ->and(parse_url(tenantUrl($this->b, '/admin/login'), PHP_URL_HOST))->toBe('b.'.config('tenancy.product_domain'))
        ->and(parse_url(tenantUrl($this->b, '/admin/login'), PHP_URL_PATH))->toBe('/admin/login');
});

test('what a test writes in a company does not reach the next test', function (int $round) {
    $before = inTenant($this->a, fn (): int => Contact::query()->count() + User::query()->count());

    inTenant($this->a, function (): void {
        Contact::factory()->create();
        User::factory()->create();
    });

    Tenant::query()->create(['id' => 'passageira', 'name' => 'Passageira'])->createDomain('passageira.'.config('tenancy.product_domain'));

    expect($before)->toBe(0)
        ->and(Tenant::query()->orderBy('id')->pluck('id')->all())->toBe(['a', 'b', 'passageira', 'principal'])
        ->and(DB::table('domains')->count())->toBe(4);
})->with([1, 2]);
