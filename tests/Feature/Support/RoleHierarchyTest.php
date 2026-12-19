<?php

use App\Enums\UserRole;
use App\Models\Role;
use App\Models\User;
use App\Support\InitialContent;
use App\Support\RoleHierarchy;

beforeEach(function () {
    app(InitialContent::class)->installPermissionsAndRoles();
});

function userWith(UserRole ...$roles): User
{
    $user = User::factory()->create();
    $user->assignRole(array_map(fn (UserRole $role): string => $role->value, $roles));

    return $user;
}

it('lets an actor outrank targets at or below its level', function () {
    $manager = userWith(UserRole::Manager);
    $admin = userWith(UserRole::Administrator);
    $otherAdmin = userWith(UserRole::Administrator);
    $super = userWith(UserRole::SuperAdmin);
    $nobody = User::factory()->create();

    expect(RoleHierarchy::outranks($manager, $admin))->toBeFalse()
        ->and(RoleHierarchy::outranks($manager, userWith(UserRole::Manager)))->toBeTrue()
        ->and(RoleHierarchy::outranks($manager, $nobody))->toBeTrue()
        ->and(RoleHierarchy::outranks($admin, $manager))->toBeTrue()
        ->and(RoleHierarchy::outranks($admin, $otherAdmin))->toBeTrue()
        ->and(RoleHierarchy::outranks($admin, $super))->toBeFalse()
        ->and(RoleHierarchy::outranks($super, $admin))->toBeTrue()
        ->and(RoleHierarchy::outranks($super, userWith(UserRole::SuperAdmin)))->toBeTrue();
});

it('counts a user with several roles by the highest one', function () {
    $both = userWith(UserRole::Manager, UserRole::Administrator);

    expect(RoleHierarchy::outranks(userWith(UserRole::Manager), $both))->toBeFalse()
        ->and(RoleHierarchy::outranks(userWith(UserRole::Administrator), $both))->toBeTrue();
});

it('lets an actor assign roles at or below its level', function () {
    $manager = userWith(UserRole::Manager);
    $super = userWith(UserRole::SuperAdmin);
    $adminRole = Role::findByName(UserRole::Administrator->value, 'web');
    $managerRole = Role::findByName(UserRole::Manager->value, 'web');
    $superRole = Role::findByName(UserRole::SuperAdmin->value, 'web');

    expect(RoleHierarchy::canAssign($manager, $adminRole))->toBeFalse()
        ->and(RoleHierarchy::canAssign($manager, $managerRole))->toBeTrue()
        ->and(RoleHierarchy::canAssign(userWith(UserRole::Administrator), $superRole))->toBeFalse()
        ->and(RoleHierarchy::canAssign($super, $superRole))->toBeTrue();
});

it('lists the assignable roles ordered by level', function () {
    expect(RoleHierarchy::assignableRoles(userWith(UserRole::Manager))->pluck('name')->all())->toBe(['atendente', 'gerente'])
        ->and(RoleHierarchy::assignableRoles(userWith(UserRole::SuperAdmin))->pluck('name')->all())->toBe(['atendente', 'gerente', 'administrador', 'super_admin'])
        ->and(RoleHierarchy::assignableRoles(User::factory()->create())->count())->toBe(0);
});

it('caps the assignable level at the actor level, unlimited for the super admin', function () {
    expect(RoleHierarchy::maxAssignableLevel(userWith(UserRole::Administrator)))->toBe(30)
        ->and(RoleHierarchy::maxAssignableLevel(userWith(UserRole::SuperAdmin)))->toBe(999);
});

it('grants the super admin every ability through the gate', function () {
    expect(userWith(UserRole::SuperAdmin)->can('qualquer_coisa'))->toBeTrue()
        ->and(User::factory()->create()->can('excluir_registros'))->toBeFalse()
        ->and(userWith(UserRole::Manager)->can('excluir_registros'))->toBeTrue()
        ->and(userWith(UserRole::Manager)->can('qualquer_coisa'))->toBeFalse();
});
