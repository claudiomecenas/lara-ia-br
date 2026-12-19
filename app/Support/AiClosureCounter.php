<?php

namespace App\Support;

use App\Models\Conversation;

/**
 * Quantas conversas fechadas pela IA ainda esperam a primeira abertura pela equipe: o número do sino.
 * Global, igual para todos os usuários.
 */
class AiClosureCounter
{
    public static function count(): int
    {
        return Conversation::query()->closedByAiPendingReview()->count();
    }
}
