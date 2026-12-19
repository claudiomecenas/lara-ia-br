<?php

namespace App\Services\Ai;

interface ConversationSummarizer
{
    /**
     * Summarize a conversation transcript in a few lines of Portuguese.
     *
     * @throws SummaryUnavailable when the model is not configured or fails
     */
    public function summarize(string $transcript): string;
}
