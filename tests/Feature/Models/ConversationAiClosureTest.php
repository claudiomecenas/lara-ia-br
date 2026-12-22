<?php

use App\Models\Conversation;
use App\Models\Message;
use App\Support\Ai\AiConfiguration;

it('defaults the ai closure fields and counts only ai messages', function () {
    $conversation = Conversation::factory()->create();
    Message::factory()->for($conversation)->ai()->count(2)->create();
    Message::factory()->for($conversation)->create();

    expect($conversation->closed_by_ai)->toBeFalse()
        ->and($conversation->ai_closure_reviewed_at)->toBeNull()
        ->and($conversation->wasClosedByAi())->toBeFalse()
        ->and($conversation->aiMessagesCount())->toBe(2);
});

it('exposes the AI configuration defaults', function () {
    expect(config('services.n8n.ai_message_limit'))->toBe(30)
        ->and(config('services.n8n.closing_reasons'))->toBe(['price' => 'Preço', 'disrespect' => 'Desrespeito', 'no_reply' => 'Sem resposta', 'other' => 'Outro'])
        ->and(AiConfiguration::defaults()->silenceHours)->toBe(24)
        ->and(config('services.ai.timezone'))->toBeNull();
});
