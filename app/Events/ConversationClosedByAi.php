<?php

namespace App\Events;

use App\Support\TenantChannel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * The AI closed a conversation that needs the team's review: alerts the team.
 */
class ConversationClosedByAi implements ShouldBroadcastNow
{
    public function __construct(
        public int $conversationId,
        public string $contactName,
        public string $reasonName,
        public string $aiName,
    ) {}

    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel(TenantChannel::name())];
    }

    public function broadcastAs(): string
    {
        return 'conversation.closed-by-ai';
    }

    /**
     * @return array{conversation_id: int, contact_name: string, reason_name: string, ai_name: string}
     */
    public function broadcastWith(): array
    {
        return [
            'conversation_id' => $this->conversationId,
            'contact_name' => $this->contactName,
            'reason_name' => $this->reasonName,
            'ai_name' => $this->aiName,
        ];
    }
}
