<?php

namespace App\Broadcasting;

use App\Models\User;
use App\Support\TenantChannel;
use Filament\Facades\Filament;

/**
 * Team channel of a company: every user of that company who can open the panel hears its conversation
 * changes and alerts. The authorization is asked on the host of the company; a channel of any other
 * company is refused.
 */
class AtendimentoChannel
{
    public function join(User $user, string $tenant): bool
    {
        return TenantChannel::isCurrent($tenant)
            && $user->canAccessPanel(Filament::getPanel('admin'));
    }
}
