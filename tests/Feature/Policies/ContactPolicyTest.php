<?php

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\Contact;
use App\Models\Role;
use App\Support\InitialContent;

it('só Gerente, Administrador e Super Admin podem unir', function () {
    expect(loginAsAttendant()->can('merge', Contact::class))->toBeFalse();
    expect(loginAsManager()->can('merge', Contact::class))->toBeTrue();
    expect(loginAsAdministrator()->can('merge', Contact::class))->toBeTrue();
    expect(loginAsSuperAdmin()->can('merge', Contact::class))->toBeTrue();
});

it('instala a permissão unir_contatos nos papéis que já existem, uma vez', function () {
    $content = app(InitialContent::class);
    $content->installPermissionsAndRoles();
    foreach ([UserRole::Manager, UserRole::Administrator] as $case) {
        Role::query()->where('name', $case->value)->firstOrFail()->revokePermissionTo(Permission::MergeContacts->value);
    }

    $content->installMergeContactsPermission();
    $content->installMergeContactsPermission();

    $holds = fn (string $name): bool => Role::query()->where('name', $name)->firstOrFail()->hasPermissionTo(Permission::MergeContacts->value);

    expect($holds(UserRole::Manager->value))->toBeTrue()
        ->and($holds(UserRole::Administrator->value))->toBeTrue()
        ->and($holds(UserRole::Attendant->value))->toBeFalse()
        ->and(Permission::MergeContacts->value)->toBe('unir_contatos')
        ->and(Permission::MergeContacts->label())->toBe('Unir contatos e trocar telefone de cliente');
});
