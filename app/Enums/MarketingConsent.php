<?php

namespace App\Enums;

enum MarketingConsent: string
{
    case Unknown = 'unknown';
    case Granted = 'granted';
    case Refused = 'refused';

    public function label(): string
    {
        return match ($this) {
            self::Unknown => 'Não informado',
            self::Granted => 'Aceita',
            self::Refused => 'Não quer receber',
        };
    }
}
