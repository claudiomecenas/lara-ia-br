<?php

namespace App\Enums;

/**
 * What the AI of the company does in the conversation. Only some can be turned on; the others are announced.
 */
enum AiFunction: string
{
    case Sdr = 'sdr';
    case Sale = 'venda';
    case Scheduling = 'agendamento';
    case FollowUp = 'follow_up';
    case ClosingTriggers = 'fechamento_gatilhos';
    case AfterSale = 'pos_venda';

    public function label(): string
    {
        return match ($this) {
            self::Sdr => 'SDR (qualificar o lead)',
            self::Sale => 'Venda na conversa',
            self::Scheduling => 'Agendamento',
            self::FollowUp => 'Follow-up',
            self::ClosingTriggers => 'Fechamento de vendas com gatilhos',
            self::AfterSale => 'Pós-venda',
        };
    }

    public function isAvailable(): bool
    {
        return match ($this) {
            self::Sdr, self::Sale => true,
            self::Scheduling, self::FollowUp, self::ClosingTriggers, self::AfterSale => false,
        };
    }
}
