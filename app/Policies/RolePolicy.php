<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\RoleHierarchy;

/**
 * Reading roles needs ver_papeis (or gerenciar_papeis); changing them needs gerenciar_papeis
 * and a level at or below the actor's. System roles are never deleted.
 */
class RolePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::ViewRoles->value) || $user->can(Permission::ManageRoles->value);
    }

    public function view(User $user, Role $role): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::ManageRoles->value);
    }

    public function update(User $user, Role $role): bool
    {
        return $user->can(Permission::ManageRoles->value) && RoleHierarchy::canAssign($user, $role);
    }

    public function delete(User $user, Role $role): bool
    {
        return $this->update($user, $role) && ! $role->is_system;
    }

    public function deleteAny(User $user): bool
    {
        return $user->can(Permission::ManageRoles->value);
    }
}
