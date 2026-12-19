<?php

namespace App\Enums;

/**
 * The system roles: created by the initial content, never deleted from the panel.
 * Authorization never checks these names (except the super admin gate); it checks permissions.
 */
enum UserRole: string
{
    case Attendant = 'atendente';
    case Manager = 'gerente';
    case Administrator = 'administrador';
    case SuperAdmin = 'super_admin';

    public function label(): string
    {
        return match ($this) {
            self::Attendant => 'Atendente',
            self::Manager => 'Gerente',
            self::Administrator => 'Administrador',
            self::SuperAdmin => 'Super Admin',
        };
    }

    public function level(): int
    {
        return match ($this) {
            self::Attendant => 10,
            self::Manager => 20,
            self::Administrator => 30,
            self::SuperAdmin => 40,
        };
    }

    /**
     * @return list<Permission>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Attendant => [],
            self::Manager => [Permission::DeleteRecords, Permission::ManageUsers, Permission::ViewRoles, Permission::ViewLegacy, Permission::TeachAi, Permission::ExportContacts, Permission::MergeContacts],
            self::Administrator => [Permission::DeleteRecords, Permission::ManageUsers, Permission::ViewRoles, Permission::ManageRoles, Permission::ViewLegacy, Permission::ManageWhatsapp, Permission::TeachAi, Permission::ExportContacts, Permission::MergeContacts],
            self::SuperAdmin => Permission::cases(),
        };
    }
}
