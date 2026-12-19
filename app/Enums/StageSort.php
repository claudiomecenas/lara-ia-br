<?php

namespace App\Enums;

/**
 * How a user orders the cards of a stage of the board. Each user picks one per stage.
 */
enum StageSort: string
{
    case Awaiting = 'awaiting';
    case Recent = 'recent';
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::Awaiting => 'Espera por resposta',
            self::Recent => 'Mais recentes',
            self::Manual => 'Manual',
        };
    }

    /**
     * @return array<string, string> value => label, in the order of the picker
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
