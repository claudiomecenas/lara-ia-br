<?php

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Policies\SettingPolicy;
use App\Support\InitialContent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission as PermissionModel;

/**
 * A person holding a role the company created itself, with exactly the given permissions.
 *
 * @param  list<Permission>  $permissions
 */
function personWithCustomRole(int $level, array $permissions): User
{
    app(InitialContent::class)->installPermissionsAndRoles();

    $role = Role::query()->create(['name' => 'supervisor', 'guard_name' => 'web', 'label' => 'Supervisor', 'level' => $level, 'is_system' => false]);
    $role->givePermissionTo(array_map(fn (Permission $permission): string => $permission->value, $permissions));

    $user = User::factory()->create();
    $user->assignRole($role->name);

    return $user;
}

it('lets only the system roles from Administrador up configure the WhatsApp account', function (UserRole $role, bool $allowed) {
    expect(loginAs($role)->can('configureWhatsapp', Setting::class))->toBe($allowed);
})->with([
    [UserRole::Attendant, false],
    [UserRole::Manager, false],
    [UserRole::Administrator, true],
    [UserRole::SuperAdmin, true],
]);

it('decides by the permission, whatever the role or its level', function () {
    $user = personWithCustomRole(15, [Permission::ConfigureWhatsapp]);

    expect($user->can('configureWhatsapp', Setting::class))->toBeTrue()
        ->and(Gate::getPolicyFor(Setting::class))->toBeInstanceOf(SettingPolicy::class);
});

it('refuses who only manages numbers and templates', function () {
    $user = personWithCustomRole(15, [Permission::ManageWhatsapp]);

    expect($user->can(Permission::ManageWhatsapp->value))->toBeTrue()
        ->and($user->can('configureWhatsapp', Setting::class))->toBeFalse();
});

it('lets only the system roles from Administrador up configure the AI', function (UserRole $role, bool $allowed) {
    expect(loginAs($role)->can('configureAi', Setting::class))->toBe($allowed);
})->with([
    [UserRole::Attendant, false],
    [UserRole::Manager, false],
    [UserRole::Administrator, true],
    [UserRole::SuperAdmin, true],
]);

it('decides the configuration of the AI by its own permission, whatever the role', function (Permission $permission, bool $allowed) {
    expect(personWithCustomRole(15, [$permission])->can('configureAi', Setting::class))->toBe($allowed);
})->with([
    [Permission::ConfigureAi, true],
    [Permission::ConfigureWhatsapp, false],
    [Permission::TeachAi, false],
]);

it('lets the Super Admin of a company that never got the permission configure the AI, and nobody else', function () {
    $superAdmin = loginAsSuperAdmin();
    $administrator = loginAsAdministrator();
    PermissionModel::query()->where('name', Permission::ConfigureAi->value)->firstOrFail()->delete();

    expect($superAdmin->fresh()?->can('configureAi', Setting::class))->toBeTrue()
        ->and($administrator->fresh()?->can('configureAi', Setting::class))->toBeFalse();
});

it('takes the permission of the AI to the existing companies by no migration', function () {
    foreach (File::allFiles(database_path('migrations')) as $file) {
        expect($file->getContents())->not->toContain(Permission::ConfigureAi->value)
            ->not->toContain('ConfigureAi');
    }

    expect(Permission::ConfigureAi->value)->toBe('configurar_ia')
        ->and(Permission::ConfigureAi->label())->toBe('Configurar a IA da empresa');
});

it('names no role in the policy', function () {
    $source = (string) file_get_contents(app_path('Policies/SettingPolicy.php'));

    expect($source)->toContain('Permission::ConfigureWhatsapp->value')
        ->toContain('Permission::ConfigureAi->value')
        ->not->toContain('UserRole')
        ->not->toContain('hasRole')
        ->not->toContain('isSuperAdmin');

    foreach (UserRole::cases() as $case) {
        expect($source)->not->toContain($case->value);
    }
});

it('installs the permission on roles that exist without it, once', function () {
    $content = app(InitialContent::class);
    $content->installPermissionsAndRoles();
    $custom = Role::query()->create(['name' => 'supervisor', 'guard_name' => 'web', 'label' => 'Supervisor', 'level' => 15, 'is_system' => false]);
    foreach ([UserRole::Administrator, UserRole::SuperAdmin] as $case) {
        Role::query()->where('name', $case->value)->firstOrFail()->revokePermissionTo(Permission::ConfigureWhatsapp->value);
    }

    $content->installConfigureWhatsappPermission();
    $content->installConfigureWhatsappPermission();

    $holds = fn (string $name): bool => Role::query()->where('name', $name)->firstOrFail()->hasPermissionTo(Permission::ConfigureWhatsapp->value);
    $permission = PermissionModel::query()->where('name', Permission::ConfigureWhatsapp->value)->get();

    expect($permission)->toHaveCount(1)
        ->and(DB::table('role_has_permissions')->where('permission_id', $permission->firstOrFail()->getKey())->count())->toBe(2)
        ->and($holds(UserRole::Administrator->value))->toBeTrue()
        ->and($holds(UserRole::SuperAdmin->value))->toBeTrue()
        ->and($holds(UserRole::Manager->value))->toBeFalse()
        ->and($holds(UserRole::Attendant->value))->toBeFalse()
        ->and($holds($custom->name))->toBeFalse()
        ->and(Permission::ConfigureWhatsapp->value)->toBe('configurar_whatsapp')
        ->and(Permission::ConfigureWhatsapp->label())->toBe('Configurar a conta do WhatsApp da empresa');
});
