<?php

namespace App\Enums;

enum ContactEmailSource: string
{
    case Manual = 'manual';
    case Conversation = 'conversation';

    public function label(): string
    {
        return match ($this) {
            self::Manual => 'Digitado',
            self::Conversation => 'Achado na conversa',
        };
    }
}
