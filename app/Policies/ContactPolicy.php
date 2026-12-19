<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;

class ContactPolicy extends RecordPolicy
{
    /**
     * Taking the emails of the whole customer base out of the system (CSV for the Brevo).
     */
    public function exportContacts(User $user): bool
    {
        return $user->can(Permission::ExportContacts->value);
    }

    /**
     * Merging two contacts and adding or removing their other numbers.
     */
    public function merge(User $user): bool
    {
        return $user->can(Permission::MergeContacts->value);
    }
}
