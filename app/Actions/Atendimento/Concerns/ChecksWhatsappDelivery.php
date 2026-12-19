<?php

namespace App\Actions\Atendimento\Concerns;

use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Conversation;

/**
 * What must hold before the panel sends something over WhatsApp, in the words the team reads.
 */
trait ChecksWhatsappDelivery
{
    public const string NO_ACTIVE_NUMBER = 'Nenhum número do WhatsApp ativo: cadastre um em Números do WhatsApp';

    public const string OUTSIDE_WINDOW = 'Fora da janela de 24 horas: envie uma mensagem de retomada';

    protected function ensureSendingNumber(Conversation $conversation): void
    {
        if ($conversation->sendingNumber() === null) {
            throw new ConversationActionNotAllowed(self::NO_ACTIVE_NUMBER);
        }
    }

    protected function ensureWindowOpen(Conversation $conversation): void
    {
        if (! $conversation->whatsappWindowOpen()) {
            throw new ConversationActionNotAllowed(self::OUTSIDE_WINDOW);
        }
    }
}
