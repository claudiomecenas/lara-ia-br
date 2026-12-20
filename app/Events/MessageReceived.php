<?php

namespace App\Events;

use App\Models\Conversation;
use App\Support\TenantChannel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Support\Str;

/**
 * A lead wrote to a conversation the team handles. Each browser decides whether to alert.
 */
class MessageReceived implements ShouldBroadcastNow
{
    public const int PREVIEW_LIMIT = 120;

    public function __construct(
        public int $conversationId,
        public ?int $assignedUserId,
        public bool $pending,
        public string $contactName,
        public string $preview,
        public int $stageId,
        public bool $stageHasPeople,
    ) {}

    public static function for(Conversation $conversation, string $body): self
    {
        return new self(
            $conversation->id,
            $conversation->assigned_user_id,
            $conversation->isPending(),
            $conversation->contact->name,
            Str::limit(trim($body), self::PREVIEW_LIMIT, ''),
            $conversation->stage_id,
            $conversation->stage->users()->exists(),
        );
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
        return 'message.received';
    }

    /**
     * @return array{conversation_id: int, assigned_user_id: int|null, pending: bool, contact_name: string, preview: string, stage_id: int, stage_has_people: bool}
     */
    public function broadcastWith(): array
    {
        return [
            'conversation_id' => $this->conversationId,
            'assigned_user_id' => $this->assignedUserId,
            'pending' => $this->pending,
            'contact_name' => $this->contactName,
            'preview' => $this->preview,
            'stage_id' => $this->stageId,
            'stage_has_people' => $this->stageHasPeople,
        ];
    }
}
