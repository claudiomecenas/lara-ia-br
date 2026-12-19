<?php

namespace App\Enums;

/**
 * Category Meta gave a message template. It sets the price: a marketing message costs several
 * times more than a utility one, so the Chat offers utility first.
 */
enum WhatsappTemplateCategory: string
{
    case Utility = 'utility';
    case Marketing = 'marketing';

    public function label(): string
    {
        return match ($this) {
            self::Utility => 'Utilidade',
            self::Marketing => 'Marketing',
        };
    }

    /**
     * @return array<string, string> value => label, utility first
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
