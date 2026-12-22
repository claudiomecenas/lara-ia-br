<?php

namespace App\Support;

use App\Enums\UserRole;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who may act on whom: a user only manages users and roles whose level does not exceed
 * their own highest level. The super admin ignores the rule.
 */
final class RoleHierarchy
{
    private const int UNLIMITED_LEVEL = 999;

    public static function outranks(User $actor, User $target): bool
    {
        return $actor->isSuperAdmin() || $target->maxLevel() <= $actor->maxLevel();
    }

    public static function canAssign(User $actor, Role $role): bool
    {
        return $actor->isSuperAdmin() || $role->level <= $actor->maxLevel();
    }

    /**
     * @return Builder<Role>
     */
    public static function assignableRoles(User $actor): Builder
    {
        return Role::query()
            ->where('level', '<=', self::maxAssignableLevel($actor))
            ->ordered();
    }

    /**
     * By the level of the role, never by its name: a role the company created counts too.
     */
    public static function isAdministratorOrAbove(User $user): bool
    {
        return $user->maxLevel() >= UserRole::Administrator->level();
    }

    /**
     * Everyone `isAdministratorOrAbove()` is true for.
     *
     * @return Builder<User>
     */
    public static function administratorsAndAbove(): Builder
    {
        return User::query()->whereHas('roles', fn (Builder $roles) => $roles->where('level', '>=', UserRole::Administrator->level()));
    }

    public static function maxAssignableLevel(User $actor): int
    {
        return $actor->isSuperAdmin() ? self::UNLIMITED_LEVEL : $actor->maxLevel();
    }
}
