<?php

namespace App\Http\Resources\Integrations;

use App\Enums\MessageType;
use App\Models\Message;
use App\Support\MessageQuote;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Message
 */
class MessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'kind' => $this->kind->value,
            'body' => $this->body,
            // Notes only: 'team' for the team's guidance to the AI, 'ai' for the AI's own; null in the other types.
            // Other team notes never reach the API (ConversationStateResource leaves them out).
            'author' => $this->type === MessageType::Note ? ($this->isAiGuidance() ? 'team' : 'ai') : null,
            'media_id' => $this->mediaId(),
            'reply_to' => $this->replyToPayload(),
            // Replies of the AI only, so she does not take one that failed for read; null in the other types.
            'delivery_status' => $this->type === MessageType::Ai ? $this->delivery_status?->value : null,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array{id: int, type: string, author: string, excerpt: string}|null
     */
    private function replyToPayload(): ?array
    {
        if (! $this->resource->relationLoaded('replyTo')) {
            return null;
        }

        $quoted = $this->resource->replyTo;

        if ($quoted === null || ! in_array($quoted->type, [MessageType::Inbound, MessageType::Outbound, MessageType::Ai], true)) {
            return null;
        }

        return [
            'id' => $quoted->id,
            'type' => $quoted->type->value,
            'author' => MessageQuote::role($quoted),
            'excerpt' => MessageQuote::excerpt($quoted),
        ];
    }
}
