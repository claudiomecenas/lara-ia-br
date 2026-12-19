<?php

use App\Enums\Permission;
use App\Enums\UserRole;

it('maps labels, levels and initial permissions', function () {
    expect(UserRole::Attendant)->label()->toBe('Atendente')->level()->toBe(10)->permissions()->toBe([])
        ->and(UserRole::Manager)->label()->toBe('Gerente')->level()->toBe(20)
        ->permissions()->toBe([Permission::DeleteRecords, Permission::ManageUsers, Permission::ViewRoles, Permission::ViewLegacy, Permission::TeachAi, Permission::ExportContacts, Permission::MergeContacts])
        ->and(UserRole::Administrator)->label()->toBe('Administrador')->level()->toBe(30)
        ->permissions()->toBe([Permission::DeleteRecords, Permission::ManageUsers, Permission::ViewRoles, Permission::ManageRoles, Permission::ViewLegacy, Permission::ManageWhatsapp, Permission::TeachAi, Permission::ExportContacts, Permission::MergeContacts])
        ->and(UserRole::SuperAdmin->value)->toBe('super_admin')
        ->and(UserRole::SuperAdmin)->label()->toBe('Super Admin')->level()->toBe(40)
        ->permissions()->toBe(Permission::cases());
});

it('labels permissions in portuguese', function () {
    expect(Permission::DeleteRecords->value)->toBe('excluir_registros')
        ->and(Permission::DeleteRecords->label())->toBe('Excluir contatos, conversas, etapas e motivos')
        ->and(Permission::ManageUsers->value)->toBe('gerenciar_usuarios')
        ->and(Permission::ManageUsers->label())->toBe('Criar, editar e excluir usuários')
        ->and(Permission::ViewRoles->value)->toBe('ver_papeis')
        ->and(Permission::ViewRoles->label())->toBe('Ver papéis e suas permissões')
        ->and(Permission::ManageRoles->value)->toBe('gerenciar_papeis')
        ->and(Permission::ManageRoles->label())->toBe('Criar, editar e excluir papéis');
});
