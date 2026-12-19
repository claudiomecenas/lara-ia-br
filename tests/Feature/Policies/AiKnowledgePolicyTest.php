<?php

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\AiKnowledge;
use App\Models\Role;
use App\Support\InitialContent;

it('lets only who may teach the AI touch the knowledge', function (UserRole $role, bool $allowed) {
    $user = loginAs($role);
    $knowledge = AiKnowledge::factory()->create();

    expect($user->can('viewAny', AiKnowledge::class))->toBe($allowed)
        ->and($user->can('view', $knowledge))->toBe($allowed)
        ->and($user->can('create', AiKnowledge::class))->toBe($allowed)
        ->and($user->can('update', $knowledge))->toBe($allowed)
        ->and($user->can('delete', $knowledge))->toBe($allowed)
        ->and($user->can('deleteAny', AiKnowledge::class))->toBe($allowed);
})->with([
    [UserRole::Attendant, false],
    [UserRole::Manager, true],
    [UserRole::Administrator, true],
    [UserRole::SuperAdmin, true],
]);

it('grants the permission to teach the AI to managers and administrators, once', function () {
    $content = app(InitialContent::class);
    $content->installPermissionsAndRoles();
    $custom = Role::query()->create(['name' => 'supervisor', 'guard_name' => 'web', 'label' => 'Supervisor', 'level' => 15, 'is_system' => false]);
    foreach ([UserRole::Manager, UserRole::Administrator] as $case) {
        Role::query()->where('name', $case->value)->firstOrFail()->revokePermissionTo(Permission::TeachAi->value);
    }

    $content->installAiKnowledgePermission();
    $content->installAiKnowledgePermission();

    $holds = fn (string $name): bool => Role::query()->where('name', $name)->firstOrFail()->hasPermissionTo(Permission::TeachAi->value);

    expect($holds(UserRole::Manager->value))->toBeTrue()
        ->and($holds(UserRole::Administrator->value))->toBeTrue()
        ->and($holds(UserRole::Attendant->value))->toBeFalse()
        ->and($holds($custom->name))->toBeFalse()
        ->and(Permission::TeachAi->value)->toBe('ensinar_ia')
        ->and(Permission::TeachAi->label())->toBe('Ensinar a IA (conhecimento das campanhas)');
});
