<?php

namespace App\Services\N8n;

interface N8nClient
{
    public function isConfigured(): bool;

    /**
     * Avisa o n8n de que há uma mensagem simulada para a IA responder.
     *
     * @throws N8nUnavailable
     */
    public function triggerSimulation(int $conversationId, int $messageId): void;

    /**
     * Pede à IA que responda de novo a uma conversa real ("Fazer a IA responder").
     * Usa a mesma entrada do workflow que a simulação: o n8n segue o caminho normal até o envio.
     *
     * @throws N8nUnavailable
     */
    public function triggerReply(int $conversationId, int $messageId): void;
}
