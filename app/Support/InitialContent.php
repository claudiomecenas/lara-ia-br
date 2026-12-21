<?php

namespace App\Support;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\ClosingReason;
use App\Models\Role;
use App\Models\Stage;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\PermissionRegistrar;

/**
 * Content the system needs to be usable right after `migrate`: permissions, system roles,
 * stages (one handled by the AI, one receiving its handoff) and closing reasons. It creates no user. Idempotent and never overwrites what exists,
 * except for repositioning/recoloring default stages that still carry their old defaults.
 * Called by the last migration outside the test suite; tests call it directly.
 */
final class InitialContent
{
    /** @var list<array{name: string, color: string, handled_by_ai: bool}> */
    private const array STAGES = [
        ['name' => 'SDR', 'color' => '#F59E0B', 'handled_by_ai' => true],
        ['name' => 'ATENDIMENTO', 'color' => '#3B82F6', 'handled_by_ai' => false],
        ['name' => 'FOLLOW UP', 'color' => '#8B5CF6', 'handled_by_ai' => false],
        ['name' => 'LOGISTICA', 'color' => '#EF4444', 'handled_by_ai' => false],
        ['name' => 'POS-VENDA', 'color' => '#10B981', 'handled_by_ai' => false],
    ];

    /** The default stage that receives the AI handoff (only while no stage is marked; afterwards the stage's flag decides). */
    private const string AI_HANDOFF_STAGE = 'ATENDIMENTO';

    /** @var array<string, int> positions the stages had before FOLLOW UP existed */
    private const array OLD_POSITIONS = ['SDR' => 0, 'ATENDIMENTO' => 1, 'LOGISTICA' => 2, 'POS-VENDA' => 3];

    /** @var array<string, string> colors that changed, by stage name */
    private const array OLD_COLORS = ['LOGISTICA' => '#8B5CF6'];

    /** @var list<string> */
    private const array CLOSING_REASONS = ['Contratou', 'Sem resposta', 'Preço', 'Desrespeito', 'Fora da área', 'Duplicado', 'Outro'];

    public function install(): void
    {
        $this->installPermissionsAndRoles();
        $this->installStages();
        $this->installAiHandoffStage();
        $this->installClosingReasons();

        $this->forgetCachedPermissions();
    }

    public function installPermissionsAndRoles(): void
    {
        foreach (Permission::cases() as $permission) {
            PermissionModel::findOrCreate($permission->value, 'web');
        }

        foreach (UserRole::cases() as $case) {
            /** @var Role $role */
            $role = Role::query()->updateOrCreate(
                ['name' => $case->value, 'guard_name' => 'web'],
                ['label' => $case->label(), 'level' => $case->level(), 'is_system' => true],
            );

            $missing = array_diff(
                array_map(fn (Permission $permission): string => $permission->value, $case->permissions()),
                $role->permissions()->pluck('name')->all(),
            );

            if ($missing !== []) {
                $role->givePermissionTo(array_values($missing));
            }
        }

        $this->forgetCachedPermissions();
    }

    /**
     * Creates the permission to register WhatsApp numbers and templates and gives it to the system
     * role that starts with it (Administrador). install() already covers it on a new database;
     * this completes an installation whose roles exist without the permission.
     */
    public function installWhatsappPermission(): void
    {
        $this->installPermission(Permission::ManageWhatsapp);
    }

    /**
     * Same again, for the permission to teach the AI (Gerente and Administrador).
     */
    public function installAiKnowledgePermission(): void
    {
        $this->installPermission(Permission::TeachAi);
    }

    /**
     * Same again, for the permission to export the contacts' emails (Gerente and Administrador).
     */
    public function installExportContactsPermission(): void
    {
        $this->installPermission(Permission::ExportContacts);
    }

    /**
     * Same again, for the permission to merge contacts and change a client's phone (Gerente and Administrador).
     */
    public function installMergeContactsPermission(): void
    {
        $this->installPermission(Permission::MergeContacts);
    }

    /**
     * Same again, for the permission to configure the WhatsApp account of the company: its credentials, its
     * verification code and the connection test (Administrador; the Super Admin holds every permission).
     */
    public function installConfigureWhatsappPermission(): void
    {
        $this->installPermission(Permission::ConfigureWhatsapp);
    }

    /**
     * Creates one permission and gives it to the system roles that start with it, for roles that
     * exist without it. Idempotent; roles that had it taken away on purpose get it back only here.
     */
    private function installPermission(Permission $permission): void
    {
        PermissionModel::findOrCreate($permission->value, 'web');

        foreach (UserRole::cases() as $case) {
            if (! in_array($permission, $case->permissions(), true)) {
                continue;
            }

            $role = Role::query()->where('name', $case->value)->where('guard_name', 'web')->first();

            if ($role !== null && ! $role->permissions()->where('name', $permission->value)->exists()) {
                $role->givePermissionTo($permission->value);
            }
        }

        $this->forgetCachedPermissions();
    }

    public function installStages(): void
    {
        foreach (self::STAGES as $position => $definition) {
            $stage = Stage::query()->where('name', $definition['name'])->first();

            if ($stage === null) {
                Stage::query()->create([
                    'name' => $definition['name'],
                    'color' => $definition['color'],
                    'position' => $position,
                    'is_active' => true,
                    'handled_by_ai' => $definition['handled_by_ai'],
                ]);

                continue;
            }

            $changes = [];

            if (isset(self::OLD_POSITIONS[$stage->name]) && $stage->position === self::OLD_POSITIONS[$stage->name] && $stage->position !== $position) {
                $changes['position'] = $position;
            }

            if (isset(self::OLD_COLORS[$stage->name]) && strcasecmp($stage->color, self::OLD_COLORS[$stage->name]) === 0) {
                $changes['color'] = $definition['color'];
            }

            if ($changes !== []) {
                $stage->update($changes);
            }
        }
    }

    /**
     * Marks ATENDIMENTO as the stage that receives the conversations the AI hands off, unless a stage
     * is already marked: the team's choice is never overwritten.
     */
    public function installAiHandoffStage(): void
    {
        if (Stage::query()->where('receives_ai_handoff', true)->exists()) {
            return;
        }

        Stage::query()->where('name', self::AI_HANDOFF_STAGE)->where('handled_by_ai', false)->first()
            ?->update(['receives_ai_handoff' => true]);
    }

    public function installClosingReasons(): void
    {
        foreach (self::CLOSING_REASONS as $position => $name) {
            ClosingReason::query()->firstOrCreate(['name' => $name], ['position' => $position, 'is_active' => true]);
        }
    }

    private function forgetCachedPermissions(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
