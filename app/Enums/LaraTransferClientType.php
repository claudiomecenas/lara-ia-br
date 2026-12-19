<?php

namespace App\Enums;

enum LaraTransferClientType: string
{
    case PF = 'PF';
    case PJ = 'PJ';
    case Partners = 'PARTNERS';
    case International = 'INTERNATIONAL';

    public function label(): string
    {
        return match ($this) {
            self::PF => 'Pessoa Física',
            self::PJ => 'Pessoa Jurídica',
            self::Partners => 'Parceiro B2B',
            self::International => 'Internacional',
        };
    }

    public function csv(): string
    {
        return match ($this) {
            self::PF => 'PF',
            self::PJ => 'PJ',
            self::Partners => 'PARCEIRO',
            self::International => 'INTERNACIONAL',
        };
    }
}
