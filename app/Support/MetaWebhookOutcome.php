<?php

namespace App\Support;

/**
 * What a Meta webhook of the company left behind: whether some item failed for an unexpected reason (Meta
 * then has to deliver the batch again) and the conversations whose newest recorded message goes to the AI.
 */
final readonly class MetaWebhookOutcome
{
    /**
     * @param  array<int, int>  $triggeredConversations  id of the conversation => id of its newest recorded message
     */
    public function __construct(
        public bool $failed = false,
        public array $triggeredConversations = [],
    ) {}
}
