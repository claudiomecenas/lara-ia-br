<?php

namespace App\Enums;

enum SimulationOutcome: string
{
    case Handoff = 'handoff';
    case Closed = 'closed';
    case Abandoned = 'abandoned';

    public function label(): string
    {
        return match ($this) {
            self::Handoff => 'Transferida',
            self::Closed => 'Fechada',
            self::Abandoned => 'Abandonada',
        };
    }
}
