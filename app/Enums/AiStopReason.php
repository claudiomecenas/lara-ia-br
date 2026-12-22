<?php

namespace App\Enums;

/**
 * Why the AI of the company is stopped: it answers no lead, and the team takes every conversation.
 */
enum AiStopReason: string
{
    case Disabled = 'disabled';
    case MonthlyCapReached = 'monthly_cap_reached';

    /**
     * The fixed note a conversation handed off for this reason carries.
     */
    public function note(): string
    {
        return match ($this) {
            self::Disabled => 'A IA da empresa foi desligada. A conversa passou para a equipe sem resumo da IA.',
            self::MonthlyCapReached => 'A IA da empresa atingiu o teto mensal de mensagens. A conversa passou para a equipe sem resumo da IA.',
        };
    }
}
