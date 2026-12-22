<?php

namespace App\Enums;

/**
 * Whether the prompt of a segment was already proven in real conversations.
 */
enum SegmentStatus: string
{
    case Draft = 'rascunho';
    case Tested = 'testado';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Rascunho',
            self::Tested => 'Testado',
        };
    }
}
