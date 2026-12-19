<?php

namespace App\Actions\Atendimento;

use App\Enums\MessageKind;
use App\Enums\MessageType;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Scopes\NotLegacy;
use App\Models\User;
use App\Support\Realtime;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class AddConversationNote
{
    public const int MAX_LENGTH = 2000;

    /**
     * Record an internal note written by the team. It never reaches the customer and does not
     * count as activity: no preview, no unread count, no awaiting-reply change.
     */
    public function handle(Conversation $conversation, User $author, string $body, string $mark = Message::NOTE_TEAM): Message
    {
        if (! in_array($mark, [Message::NOTE_TEAM, Message::NOTE_TRANSFER], true)) {
            throw new InvalidArgumentException("Unknown note mark: {$mark}");
        }

        $body = trim($body);

        if ($body === '') {
            throw new ConversationActionNotAllowed('Escreva a nota antes de enviar');
        }

        if (mb_strlen($body) > self::MAX_LENGTH) {
            throw new ConversationActionNotAllowed('A nota passa de '.number_format(self::MAX_LENGTH, 0, ',', '.').' caracteres');
        }

        return DB::transaction(function () use ($conversation, $author, $body, $mark): Message {
            // Simulations accept notes; legacy is reached only to be refused with the closed message.
            $locked = Conversation::withSimulations()
                ->withoutGlobalScope(NotLegacy::class)
                ->lockForUpdate()
                ->findOrFail($conversation->id);

            if (! $locked->isOpen() || $locked->is_legacy) {
                throw new ConversationActionNotAllowed('Conversa fechada não recebe nota');
            }

            $note = $locked->messages()->create([
                'type' => MessageType::Note,
                'kind' => MessageKind::Text,
                'user_id' => $author->id,
                'sender_name' => $author->name,
                'body' => $body,
                'wamid' => null,
                'reply_to_message_id' => null,
                'media_path' => null,
                'media_mime' => null,
                // Written while the AI attends: guidance the AI reads in this conversation.
                'meta' => $mark === Message::NOTE_TEAM && $locked->isHandledByAi()
                    ? ['note' => $mark, 'for_ai' => true]
                    : ['note' => $mark],
            ]);

            Realtime::conversationChanged($locked->id);

            return $note;
        });
    }
}
