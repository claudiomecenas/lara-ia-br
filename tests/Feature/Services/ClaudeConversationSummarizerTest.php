<?php

use Anthropic\Client;
use App\Services\Ai\ClaudeConversationSummarizer;
use App\Services\Ai\SummaryUnavailable;
use Illuminate\Support\Facades\Log;

it('logs a warning and throws when the model call fails', function () {
    Log::spy();
    $client = new Client(apiKey: 'sk-ant-test', baseUrl: 'http://127.0.0.1:9', requestOptions: ['timeout' => 1, 'maxRetries' => 0]);
    $summarizer = new ClaudeConversationSummarizer($client, 'claude-haiku-5-5');

    expect(fn () => $summarizer->summarize('Cliente: oi'))->toThrow(SummaryUnavailable::class);

    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message): bool => str_contains($message, 'resumo'));
});
