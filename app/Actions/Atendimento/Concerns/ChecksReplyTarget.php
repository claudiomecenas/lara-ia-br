<?php

namespace App\Actions\Atendimento\Concerns;

use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Conversation;
use App\Models\Message;

/**
 * The message a team reply quotes must belong to the conversation and be one WhatsApp can quote.
 * Call with the conversation locked, inside a transaction, before writing anything.
 */
trait ChecksReplyTarget
{
    protected function replyTarget(Conversation $locked, ?int $replyToMessageId): ?int
    {
        if ($replyToMessageId === null) {
            return null;
        }

        $target = Message::query()->find($replyToMessageId);

        if ($target === null || $target->conversation_id !== $locked->id || ! $target->isQuotable()) {
            throw new ConversationActionNotAllowed('Não é possível responder a esta mensagem.');
        }

        return $target->id;
    }
}
