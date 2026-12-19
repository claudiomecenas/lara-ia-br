<?php

namespace App\Actions\Atendimento;

use App\Actions\Atendimento\Concerns\LocksConversation;
use App\Enums\MessageKind;
use App\Enums\MessageType;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Support\Facades\DB;

class RecordAiMessage
{
    use LocksConversation;

    public function handle(Conversation $conversation, string $body, string $aiName, ?string $wamid = null): Message
    {
        $message = DB::transaction(function () use ($conversation, $body, $aiName, $wamid): Message {
            $locked = $this->lockConversation($conversation);

            // The n8n retries right after sending: the message already recorded answers the retry,
            // even if the conversation has left the AI meanwhile.
            if ($wamid !== null) {
                $existing = Message::query()->where('wamid', $wamid)->first();

                if ($existing !== null && $existing->conversation_id === $locked->id && $existing->type === MessageType::Ai) {
                    return $existing;
                }

                // Already used by another message (another conversation, or not a reply of the AI):
                // the lead has the reply, so record it without the id.
                if ($existing !== null) {
                    $wamid = null;
                }
            }

            if (! $locked->isOpen() || ! $locked->isHandledByAi()) {
                throw new ConversationActionNotAllowed('A conversa não está com a IA');
            }

            $message = $locked->messages()->create([
                'type' => MessageType::Ai,
                'kind' => MessageKind::Text,
                'user_id' => null,
                'sender_name' => $aiName,
                'body' => $body,
                'wamid' => $wamid,
                'reply_to_message_id' => null,
                'media_path' => null,
                'media_mime' => null,
                'meta' => null,
            ]);

            $locked->recordActivity($message);

            return $message;
        });

        $conversation->refresh();

        return $message;
    }
}
