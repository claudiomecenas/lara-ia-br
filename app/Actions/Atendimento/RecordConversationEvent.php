<?php

namespace App\Actions\Atendimento;

use App\Enums\MessageKind;
use App\Enums\MessageType;
use App\Models\Conversation;
use App\Models\Message;

class RecordConversationEvent
{
    public function handle(Conversation $conversation, string $body): Message
    {
        return $conversation->messages()->create([
            'type' => MessageType::Event,
            'kind' => MessageKind::Text,
            'user_id' => null,
            'sender_name' => null,
            'body' => $body,
            'wamid' => null,
            'reply_to_message_id' => null,
            'media_path' => null,
            'media_mime' => null,
            'meta' => null,
        ]);
    }
}
