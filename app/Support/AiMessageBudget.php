<?php

namespace App\Support;

use App\Models\Conversation;

/**
 * Teto de mensagens da IA por conversa. É só um aviso para o n8n: gravar nunca é recusado.
 */
class AiMessageBudget
{
    /**
     * @return array{sent: int, limit: int, remaining: int, limit_reached: bool}
     */
    public static function for(Conversation $conversation): array
    {
        $sent = $conversation->aiMessagesCount();
        $limit = (int) config('services.n8n.ai_message_limit');

        return [
            'sent' => $sent,
            'limit' => $limit,
            'remaining' => max(0, $limit - $sent),
            'limit_reached' => $sent >= $limit,
        ];
    }
}
