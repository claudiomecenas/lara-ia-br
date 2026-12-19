<?php

namespace App\Enums;

enum ContactEmailSource: string
{
    case Manual = 'manual';
    case JetSales = 'jetsales';
    case Conversation = 'conversation';

    public function label(): string
    {
        return match ($this) {
            self::Manual => 'Digitado',
            self::JetSales => 'JetSales',
            self::Conversation => 'Achado na conversa',
        };
    }
}
