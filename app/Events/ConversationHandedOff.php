<?php

namespace App\Events;

use App\Support\TenantChannel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * The AI handed a conversation to the team: it always alerts, with its own sound and highlight.
 */
class ConversationHandedOff implements ShouldBroadcastNow
{
    public function __construct(
        public int $conversationId,
        public string $contactName,
        public string $stageName,
        public string $aiName,
        public int $stageId,
        public bool $stageHasPeople,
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
        return 'conversation.handed-off';
    }

    /**
     * @return array{conversation_id: int, contact_name: string, stage_name: string, ai_name: string, stage_id: int, stage_has_people: bool}
     */
    public function broadcastWith(): array
    {
        return [
            'conversation_id' => $this->conversationId,
            'contact_name' => $this->contactName,
            'stage_name' => $this->stageName,
            'ai_name' => $this->aiName,
            'stage_id' => $this->stageId,
            'stage_has_people' => $this->stageHasPeople,
        ];
    }
}
