<?php

use App\Models\Role;

it('orders roles by level then label', function () {
    Role::query()->create(['name' => 'b', 'guard_name' => 'web', 'label' => 'B', 'level' => 20, 'is_system' => false]);
    Role::query()->create(['name' => 'c', 'guard_name' => 'web', 'label' => 'C', 'level' => 10, 'is_system' => false]);
    Role::query()->create(['name' => 'a', 'guard_name' => 'web', 'label' => 'A', 'level' => 20, 'is_system' => false]);

    expect(Role::query()->ordered()->pluck('name')->all())->toBe(['c', 'a', 'b']);
});

it('casts level and is_system', function () {
    $role = Role::query()->create(['name' => 'x', 'guard_name' => 'web', 'label' => 'X', 'level' => '30', 'is_system' => '1']);

    expect($role->fresh())->level->toBe(30)->is_system->toBeTrue();
});

it('falls back to the name when the label is empty', function () {
    $role = Role::query()->create(['name' => 'legacy', 'guard_name' => 'web', 'label' => '', 'level' => 10, 'is_system' => false]);

    expect($role->displayLabel())->toBe('legacy');
    $role->label = 'Legado';
    expect($role->displayLabel())->toBe('Legado');
});
