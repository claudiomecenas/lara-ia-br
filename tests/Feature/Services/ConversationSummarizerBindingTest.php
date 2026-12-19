<?php

use App\Services\Ai\ClaudeConversationSummarizer;
use App\Services\Ai\ConversationSummarizer;
use App\Services\Ai\NullConversationSummarizer;
use App\Services\Ai\SummaryUnavailable;

it('binds the null summarizer without an api key', function () {
    config()->set('services.anthropic.key', '');

    $summarizer = app(ConversationSummarizer::class);

    expect($summarizer)->toBeInstanceOf(NullConversationSummarizer::class)
        ->and(fn () => $summarizer->summarize('x'))->toThrow(SummaryUnavailable::class);
});

it('binds the claude summarizer with an api key', function () {
    config()->set('services.anthropic.key', 'sk-ant-test');

    expect(app(ConversationSummarizer::class))->toBeInstanceOf(ClaudeConversationSummarizer::class);
});
