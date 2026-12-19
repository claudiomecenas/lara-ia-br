<?php

namespace App\Enums;

enum ContactSource: string
{
    case Whatsapp = 'whatsapp';
    case Manual = 'manual';
    case JetSales = 'jetsales';
    case LaraTransfer = 'laratransfer';
    case Simulation = 'simulation';

    public function label(): string
    {
        return match ($this) {
            self::Whatsapp => 'WhatsApp',
            self::Manual => 'Manual',
            self::JetSales => 'JetSales',
            self::LaraTransfer => 'LaraTransfer',
            self::Simulation => 'Simulação',
        };
    }
}
