<?php

namespace App\Enums;

/**
 * How long the replies of the AI of the company are.
 */
enum AiReplyLength: string
{
    case Short = 'curtas';
    case Medium = 'medias';

    public function label(): string
    {
        return match ($this) {
            self::Short => 'Curtas',
            self::Medium => 'Médias',
        };
    }
}
