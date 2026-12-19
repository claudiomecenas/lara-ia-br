<?php

namespace App\Enums;

enum SimulationVerdict: string
{
    case Ok = 'ok';
    case Wrong = 'wrong';

    public function label(): string
    {
        return match ($this) {
            self::Ok => 'Comportou-se bem',
            self::Wrong => 'Errou',
        };
    }
}
