<?php

namespace App\Support;

use App\Models\Conversation;
use App\Models\User;

/**
 * How many open conversations wait for an attendant: the number on the Pendentes tab and on the
 * phone navigation bar. Follows the stages of the user; simulations are left out by the model's scope.
 */
class PendingCounter
{
    public static function count(User $user): int
    {
        return Conversation::query()->pendingFor($user)->count();
    }
}
