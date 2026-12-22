<?php

namespace App\Actions\Atendimento\Concerns;

use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Support\Ai\AiUsageMeter;

/**
 * The simulator spends the model like a real lead does: it works with the AI off, to test before turning it on,
 * but not with the monthly cap reached.
 */
trait ChecksMonthlyCap
{
    protected function ensureBelowMonthlyCap(): void
    {
        $usage = AiUsageMeter::current();

        if ($usage->isAtCap()) {
            throw new ConversationActionNotAllowed("A IA atingiu o teto mensal de {$usage->cap} mensagens. O Simulador volta no mês seguinte ou quando o teto subir");
        }
    }
}
