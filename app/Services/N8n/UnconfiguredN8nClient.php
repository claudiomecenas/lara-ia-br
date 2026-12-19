<?php

namespace App\Services\N8n;

/**
 * Ligado enquanto não há webhook do n8n para o simulador: todo disparo falha.
 */
final class UnconfiguredN8nClient implements N8nClient
{
    public function isConfigured(): bool
    {
        return false;
    }

    public function triggerSimulation(int $conversationId, int $messageId): void
    {
        throw new N8nUnavailable('Webhook do n8n não configurado');
    }

    public function triggerReply(int $conversationId, int $messageId): void
    {
        throw new N8nUnavailable('Webhook do n8n não configurado');
    }
}
