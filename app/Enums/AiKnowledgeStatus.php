<?php

namespace App\Enums;

/**
 * Who receives a piece of knowledge the team taught the AI.
 */
enum AiKnowledgeStatus: string
{
    /** Only the simulator's conversations: the text is being checked before it reaches real leads. */
    case Testing = 'testing';
    case Active = 'active';
    case Inactive = 'inactive';

    public function label(): string
    {
        return match ($this) {
            self::Testing => 'Em teste (só no Simulador)',
            self::Active => 'Ativo',
            self::Inactive => 'Inativo',
        };
    }
}
