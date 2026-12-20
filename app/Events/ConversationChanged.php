<?php

namespace App\Events;

use App\Models\Conversation;
use App\Support\TenantChannel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * Something about a conversation changed; screens re-query it. Carries ids only.
 */
class ConversationChanged implements ShouldBroadcastNow
{
    public function __construct(
        public int $conversationId,
        public ?int $stageId,
        public ?int $assignedUserId,
        public bool $closed,
    ) {}

    public static function for(Conversation $conversation): self
    {
        return new self($conversation->id, $conversation->stage_id, $conversation->assigned_user_id, $conversation->closed_at !== null);
    }

    /**
     * The conversation was deleted: screens drop it.
     */
    public static function removed(int $conversationId): self
    {
        return new self($conversationId, null, null, true);
    }

    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel(TenantChannel::name())];
    }

    public function broadcastAs(): string
    {
        return 'conversation.changed';
    }

    /**
     * @return array{conversation_id: int, stage_id: int|null, assigned_user_id: int|null, closed: bool}
     */
    public function broadcastWith(): array
    {
        return [
            'conversation_id' => $this->conversationId,
            'stage_id' => $this->stageId,
            'assigned_user_id' => $this->assignedUserId,
            'closed' => $this->closed,
        ];
    }
}
