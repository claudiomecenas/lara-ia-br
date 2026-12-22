<?php

namespace App\Enums;

/**
 * How the AI of the company addresses the lead.
 */
enum AiAddress: string
{
    case Informal = 'voce';
    case Formal = 'senhor_senhora';

    public function label(): string
    {
        return match ($this) {
            self::Informal => 'Você',
            self::Formal => 'Senhor/senhora',
        };
    }
}
