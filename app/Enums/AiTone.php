<?php

namespace App\Enums;

/**
 * The tone the AI of the company writes in.
 */
enum AiTone: string
{
    case Formal = 'formal';
    case ProfessionalFriendly = 'profissional_cordial';
    case Relaxed = 'descontraido';

    public function label(): string
    {
        return match ($this) {
            self::Formal => 'Formal',
            self::ProfessionalFriendly => 'Profissional e cordial',
            self::Relaxed => 'Descontraído',
        };
    }
}
