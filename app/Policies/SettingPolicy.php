<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;

/**
 * The configurations of the company. The WhatsApp account (its credentials, its verification code and the
 * connection test) needs a permission of its own, apart from the one that registers numbers and templates:
 * whoever holds it can point the whole company at another account. So does the AI: what it says to the leads,
 * where it hands them off and whether it is on.
 */
class SettingPolicy
{
    public function configureWhatsapp(User $user): bool
    {
        return $user->can(Permission::ConfigureWhatsapp->value);
    }

    public function configureAi(User $user): bool
    {
        return $user->can(Permission::ConfigureAi->value);
    }
}
