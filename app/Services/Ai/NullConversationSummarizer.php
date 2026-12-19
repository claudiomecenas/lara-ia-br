<?php

namespace App\Services\Ai;

/**
 * Bound when no AI key is configured: the attendant writes the summary from scratch.
 */
final class NullConversationSummarizer implements ConversationSummarizer
{
    public function summarize(string $transcript): string
    {
        throw new SummaryUnavailable('Modelo de resumo não configurado');
    }
}
