<?php

namespace App\Enums;

/**
 * How much emoji the AI of the company uses.
 */
enum AiEmoji: string
{
    case Never = 'nunca';
    case Few = 'pouco';
    case Freely = 'a_vontade';

    public function label(): string
    {
        return match ($this) {
            self::Never => 'Nunca',
            self::Few => 'Pouco',
            self::Freely => 'À vontade',
        };
    }
}
