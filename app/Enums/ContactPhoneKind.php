<?php

namespace App\Enums;

enum ContactPhoneKind: string
{
    case Previous = 'previous';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Previous => 'Número antigo',
            self::Other => 'Outro número',
        };
    }
}
