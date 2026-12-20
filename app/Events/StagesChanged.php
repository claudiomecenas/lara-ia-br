<?php

namespace App\Events;

use App\Support\TenantChannel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * Stages were created, edited, reordered or deleted; the Kanban re-queries its columns.
 */
class StagesChanged implements ShouldBroadcastNow
{
    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel(TenantChannel::name())];
    }

    public function broadcastAs(): string
    {
        return 'stages.changed';
    }

    /**
     * @return array<string, never>
     */
    public function broadcastWith(): array
    {
        return [];
    }
}
