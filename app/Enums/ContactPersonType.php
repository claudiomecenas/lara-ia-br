<?php

namespace App\Enums;

enum ContactPersonType: string
{
    case Person = 'person';
    case Company = 'company';

    public function label(): string
    {
        return match ($this) {
            self::Person => 'Pessoa física',
            self::Company => 'Empresa',
        };
    }
}
