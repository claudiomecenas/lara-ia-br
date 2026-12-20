<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;

/**
 * The configurations of the company. The WhatsApp account (its credentials, its verification code and the
 * connection test) needs a permission of its own, apart from the one that registers numbers and templates:
 * whoever holds it can point the whole company at another account.
 */
class SettingPolicy
{
    public function configureWhatsapp(User $user): bool
    {
        return $user->can(Permission::ConfigureWhatsapp->value);
    }
}
