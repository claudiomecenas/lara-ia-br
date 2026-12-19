<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Registers (stages, closing reasons, contacts, conversations): anyone who enters the panel
 * views, creates and edits; deleting needs the permission.
 */
abstract class RecordPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Model $record): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Model $record): bool
    {
        return true;
    }

    public function delete(User $user, Model $record): bool
    {
        return $user->can(Permission::DeleteRecords->value);
    }

    public function deleteAny(User $user): bool
    {
        return $user->can(Permission::DeleteRecords->value);
    }

    public function restore(User $user, Model $record): bool
    {
        return $user->can(Permission::DeleteRecords->value);
    }

    public function restoreAny(User $user): bool
    {
        return $user->can(Permission::DeleteRecords->value);
    }
}
