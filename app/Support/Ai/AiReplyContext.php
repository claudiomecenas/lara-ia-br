<?php

namespace App\Support\Ai;

/**
 * Where a reply of the AI comes from: the message of the lead it answers, the access key of the call that recorded
 * it and the tokens the model spent. Each field is null when who records the reply does not know it.
 */
final readonly class AiReplyContext
{
    public function __construct(
        public ?int $leadMessageId = null,
        public ?int $accessKeyId = null,
        public ?int $inputTokens = null,
        public ?int $outputTokens = null,
    ) {}
}
