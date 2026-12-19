<?php

namespace App\Actions\Atendimento;

use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Message;
use App\Models\Simulation;
use App\Services\N8n\N8nClient;
use App\Services\N8n\N8nUnavailable;

class SendSimulatedLeadMessage
{
    private const int MAX_LENGTH = 4000;

    public function __construct(
        private RecordInboundMessage $recordInbound,
        private RecordConversationEvent $recordEvent,
        private N8nClient $n8n,
    ) {}

    /**
     * Grava a mensagem que o testador escreveu como se fosse o lead e aciona a Bela pelo n8n.
     * A mensagem fica gravada mesmo quando o n8n falha; a falha vira um evento na conversa.
     */
    public function handle(Simulation $simulation, string $body): Message
    {
        $body = trim($body);

        if ($body === '') {
            throw new ConversationActionNotAllowed('Escreva a mensagem do lead');
        }

        if (mb_strlen($body) > self::MAX_LENGTH) {
            throw new ConversationActionNotAllowed('A mensagem passa de '.self::MAX_LENGTH.' caracteres');
        }

        if (! $simulation->isOpen()) {
            throw new ConversationActionNotAllowed('A simulação já terminou');
        }

        $conversation = $simulation->conversation;
        $message = $this->recordInbound->handle($conversation, $body);

        try {
            $this->n8n->triggerSimulation($conversation->id, $message->id);
        } catch (N8nUnavailable $e) {
            $this->recordEvent->handle($conversation, 'Não foi possível acionar a Bela: '.$e->getMessage());

            throw new ConversationActionNotAllowed('Não foi possível acionar a Bela');
        }

        return $message;
    }
}
