<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;
use App\Support\RoleHierarchy;

/**
 * User management needs the permission; acting on another user also needs to outrank them
 * (see RoleHierarchy). Users edit themselves but never delete themselves.
 */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::ManageUsers->value);
    }

    public function view(User $user, User $target): bool
    {
        return $user->can(Permission::ManageUsers->value);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::ManageUsers->value);
    }

    public function update(User $user, User $target): bool
    {
        return $user->can(Permission::ManageUsers->value)
            && ($user->is($target) || RoleHierarchy::outranks($user, $target));
    }

    public function delete(User $user, User $target): bool
    {
        return $user->can(Permission::ManageUsers->value)
            && ! $user->is($target)
            && RoleHierarchy::outranks($user, $target);
    }

    public function deleteAny(User $user): bool
    {
        return $user->can(Permission::ManageUsers->value);
    }
}
