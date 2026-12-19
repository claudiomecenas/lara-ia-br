<?php

use App\Enums\UserRole;
use App\Models\User;
use App\Support\InitialContent;

beforeEach(fn () => app(InitialContent::class)->installPermissionsAndRoles());

function userAs(UserRole ...$roles): User
{
    $user = User::factory()->create();
    $user->assignRole(array_map(fn (UserRole $role): string => $role->value, $roles));

    return $user;
}

it('keeps attendants and users without a role out of user management', function () {
    $target = User::factory()->create();

    foreach ([User::factory()->create(), userAs(UserRole::Attendant)] as $user) {
        expect($user->can('viewAny', User::class))->toBeFalse()
            ->and($user->can('create', User::class))->toBeFalse()
            ->and($user->can('update', $target))->toBeFalse()
            ->and($user->can('delete', $target))->toBeFalse();
    }
});

it('lets a manager handle users up to manager level', function () {
    $manager = userAs(UserRole::Manager);

    expect($manager->can('viewAny', User::class))->toBeTrue()
        ->and($manager->can('create', User::class))->toBeTrue()
        ->and($manager->can('update', userAs(UserRole::Attendant)))->toBeTrue()
        ->and($manager->can('update', userAs(UserRole::Manager)))->toBeTrue()
        ->and($manager->can('delete', userAs(UserRole::Manager)))->toBeTrue()
        ->and($manager->can('update', userAs(UserRole::Administrator)))->toBeFalse()
        ->and($manager->can('delete', userAs(UserRole::Administrator)))->toBeFalse()
        ->and($manager->can('update', userAs(UserRole::SuperAdmin)))->toBeFalse()
        ->and($manager->can('delete', userAs(UserRole::SuperAdmin)))->toBeFalse()
        ->and($manager->can('update', userAs(UserRole::Manager, UserRole::Administrator)))->toBeFalse();
});

it('lets an administrator handle everyone but the super admin', function () {
    $admin = userAs(UserRole::Administrator);

    expect($admin->can('update', userAs(UserRole::Manager, UserRole::Administrator)))->toBeTrue()
        ->and($admin->can('delete', userAs(UserRole::Administrator)))->toBeTrue()
        ->and($admin->can('update', userAs(UserRole::SuperAdmin)))->toBeFalse()
        ->and($admin->can('delete', userAs(UserRole::SuperAdmin)))->toBeFalse();
});

it('lets users edit but never delete themselves', function () {
    $manager = userAs(UserRole::Manager);
    $admin = userAs(UserRole::Administrator);

    expect($manager->can('update', $manager))->toBeTrue()
        ->and($manager->can('delete', $manager))->toBeFalse()
        ->and($admin->can('delete', $admin))->toBeFalse();
});
