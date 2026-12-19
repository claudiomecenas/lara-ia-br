<?php

namespace App\Enums;

enum ContactEmailSource: string
{
    case Manual = 'manual';
    case JetSales = 'jetsales';
    case Conversation = 'conversation';
    case LaraTransfer = 'laratransfer';

    public function label(): string
    {
        return match ($this) {
            self::Manual => 'Digitado',
            self::JetSales => 'JetSales',
            self::Conversation => 'Achado na conversa',
            self::LaraTransfer => 'LaraTransfer',
        };
    }
}
