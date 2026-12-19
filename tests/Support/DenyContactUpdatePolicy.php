<?php

namespace Tests\Support;

use App\Models\User;
use App\Policies\ContactPolicy;
use Illuminate\Database\Eloquent\Model;

final class DenyContactUpdatePolicy extends ContactPolicy
{
    public function update(User $user, Model $record): bool
    {
        return false;
    }
}
