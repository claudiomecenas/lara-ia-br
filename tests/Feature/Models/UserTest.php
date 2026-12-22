<?php

use App\Enums\UserRole;
use App\Models\User;
use App\Support\InitialContent;
use Filament\Panel;

beforeEach(fn () => app(InitialContent::class)->installPermissionsAndRoles());

it('has level zero without a role', function () {
    expect(User::factory()->create()->maxLevel())->toBe(0);
});

it('takes the highest level among its roles', function () {
    $user = User::factory()->create();
    $user->assignRole(UserRole::Manager->value, UserRole::Administrator->value);

    expect($user->maxLevel())->toBe(30);
});

it('knows whether it is the super admin', function () {
    $super = User::factory()->create();
    $super->assignRole(UserRole::SuperAdmin->value);
    $admin = User::factory()->create();
    $admin->assignRole(UserRole::Administrator->value);

    expect($super->isSuperAdmin())->toBeTrue()
        ->and($admin->isSuperAdmin())->toBeFalse();
});

it('enters only the panel of the company', function () {
    $user = User::factory()->create();

    expect($user->canAccessPanel(Panel::make()->id('admin')))->toBeTrue()
        ->and($user->canAccessPanel(Panel::make()->id('platform')))->toBeFalse();
});
