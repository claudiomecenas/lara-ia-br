<?php

namespace Tests\Support;

use App\Services\Ai\ConversationSummarizer;
use App\Services\Ai\SummaryUnavailable;

final class FakeConversationSummarizer implements ConversationSummarizer
{
    public ?string $lastTranscript = null;

    public function __construct(private ?string $summary) {}

    public function summarize(string $transcript): string
    {
        $this->lastTranscript = $transcript;

        return $this->summary ?? throw new SummaryUnavailable('fake');
    }
}
