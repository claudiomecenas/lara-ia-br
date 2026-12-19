<?php

namespace App\Enums;

/**
 * Which view of the board a user has open: the stages (columns) or the team (one column per attendant).
 */
enum BoardView: string
{
    case Stages = 'stages';
    case Team = 'team';

    public function label(): string
    {
        return match ($this) {
            self::Stages => 'Por etapas',
            self::Team => 'Por time',
        };
    }
}
