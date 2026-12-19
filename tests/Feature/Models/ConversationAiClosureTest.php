<?php

use App\Models\Conversation;
use App\Models\Message;

it('defaults the ai closure fields and counts only ai messages', function () {
    $conversation = Conversation::factory()->create();
    Message::factory()->for($conversation)->ai()->count(2)->create();
    Message::factory()->for($conversation)->create();

    expect($conversation->closed_by_ai)->toBeFalse()
        ->and($conversation->ai_closure_reviewed_at)->toBeNull()
        ->and($conversation->contact_context)->toBeNull()
        ->and($conversation->wasClosedByAi())->toBeFalse()
        ->and($conversation->aiMessagesCount())->toBe(2);
});

it('exposes the bela configuration defaults', function () {
    expect(config('services.n8n.ai_message_limit'))->toBe(30)
        ->and(config('services.n8n.closing_reasons'))->toBe(['price' => 'Preço', 'disrespect' => 'Desrespeito', 'no_reply' => 'Sem resposta', 'other' => 'Outro'])
        ->and(config('services.bela.silence_hours'))->toBe(24)
        ->and(config('services.bela.timezone'))->toBe('America/Sao_Paulo')
        ->and(config('services.laratransfer.timeout'))->toBe(3)
        ->and(config('services.laratransfer.transfers_limit'))->toBe(10);
});
