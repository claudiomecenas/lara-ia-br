<?php

namespace App\Support\Ai;

use App\Enums\AiAddress;
use App\Enums\AiEmoji;
use App\Enums\AiFunction;
use App\Enums\AiReplyLength;
use App\Enums\AiTone;
use App\Enums\SegmentStatus;

/**
 * One line of business of the catalog: what it adds to the prompt and what it suggests for the screen.
 */
final readonly class Segment
{
    /**
     * @param  string  $id  stable identifier, in kebab-case: it is what a company stores
     * @param  array{tone: AiTone, address: AiAddress, emoji: AiEmoji, length: AiReplyLength}  $suggestedStyle
     * @param  list<AiFunction>  $suggestedFunctions
     * @param  list<string>  $qualifyingQuestions
     * @param  list<array{title: string, content: string}>  $suggestedKnowledge
     * @param  list<'saude'|'farmacia'|'advocacia'>  $restrictions  the texts of `resources/ai/restrictions` that always follow the prompt; the company cannot edit them
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $prompt,
        public array $suggestedStyle,
        public array $suggestedFunctions,
        public array $qualifyingQuestions,
        public array $suggestedKnowledge,
        public SegmentStatus $status,
        public array $restrictions = [],
    ) {}
}
