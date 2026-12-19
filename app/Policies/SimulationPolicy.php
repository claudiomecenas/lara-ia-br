<?php

namespace App\Policies;

use App\Models\Simulation;
use App\Models\User;

/**
 * Anyone in the panel tests the Bela and sees the simulations; only the tester acts on one
 * (sends messages, ends it, evaluates it). Simulations are never deleted from the panel.
 */
class SimulationPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Simulation $simulation): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Simulation $simulation): bool
    {
        return $user->id === $simulation->user_id;
    }
}
