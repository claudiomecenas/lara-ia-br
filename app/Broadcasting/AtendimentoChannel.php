<?php

namespace App\Broadcasting;

use App\Models\User;
use Filament\Facades\Filament;

/**
 * Team channel: every user who can open the panel hears conversation changes and alerts.
 */
class AtendimentoChannel
{
    public function join(User $user): bool
    {
        return $user->canAccessPanel(Filament::getPanel('admin'));
    }
}
