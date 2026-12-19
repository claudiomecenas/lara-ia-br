<?php

use App\Enums\UserRole;
use App\Models\Role;
use App\Models\User;
use App\Support\InitialContent;

beforeEach(fn () => app(InitialContent::class)->installPermissionsAndRoles());

function actorAs(UserRole $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role->value);

    return $user;
}

function systemRole(UserRole $role): Role
{
    return Role::findByName($role->value, 'web');
}

function customRole(int $level): Role
{
    return Role::query()->create(['name' => 'custom_'.$level, 'guard_name' => 'web', 'label' => 'Custom '.$level, 'level' => $level, 'is_system' => false]);
}

it('keeps attendants away from roles', function () {
    $attendant = actorAs(UserRole::Attendant);

    expect($attendant->can('viewAny', Role::class))->toBeFalse()
        ->and($attendant->can('view', systemRole(UserRole::Attendant)))->toBeFalse()
        ->and($attendant->can('create', Role::class))->toBeFalse();
});

it('lets managers read roles but not change them', function () {
    $manager = actorAs(UserRole::Manager);
    $role = systemRole(UserRole::Attendant);

    expect($manager->can('viewAny', Role::class))->toBeTrue()
        ->and($manager->can('view', $role))->toBeTrue()
        ->and($manager->can('create', Role::class))->toBeFalse()
        ->and($manager->can('update', $role))->toBeFalse()
        ->and($manager->can('delete', $role))->toBeFalse()
        ->and($manager->can('deleteAny', Role::class))->toBeFalse();
});

it('lets administrators manage roles up to their level, never deleting system ones', function () {
    $admin = actorAs(UserRole::Administrator);

    expect($admin->can('create', Role::class))->toBeTrue()
        ->and($admin->can('update', systemRole(UserRole::Manager)))->toBeTrue()
        ->and($admin->can('update', systemRole(UserRole::Administrator)))->toBeTrue()
        ->and($admin->can('update', systemRole(UserRole::SuperAdmin)))->toBeFalse()
        ->and($admin->can('delete', systemRole(UserRole::Manager)))->toBeFalse()
        ->and($admin->can('delete', customRole(30)))->toBeTrue()
        ->and($admin->can('delete', customRole(35)))->toBeFalse()
        ->and($admin->can('deleteAny', Role::class))->toBeTrue();
});

it('lets the super admin do everything', function () {
    $super = actorAs(UserRole::SuperAdmin);

    expect($super->can('update', systemRole(UserRole::SuperAdmin)))->toBeTrue()
        ->and($super->can('delete', customRole(50)))->toBeTrue();
});
