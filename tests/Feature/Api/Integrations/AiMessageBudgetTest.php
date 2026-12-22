<?php

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Models\User;
use Carbon\CarbonImmutable;

beforeEach(function () {
    useIntegrationSecret();
    $this->sdr = Stage::factory()->handledByAi()->create(['name' => 'SDR', 'position' => 0]);
    Stage::factory()->create(['name' => 'ATENDIMENTO', 'position' => 1]);
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('reports the ai message budget, the ai block and the local time with the history', function () {
    config(['services.n8n.ai_message_limit' => 5]);
    useAiConfiguration([
        'name' => 'Zeta',
        'googleReviewsUrl' => 'https://exemplo.invalido/avaliacoes',
        'businessHours' => 'de segunda a sábado, das 8h às 20h',
    ]);
    CarbonImmutable::setTestNow('2026-10-19 17:32:00');
    $conversation = Conversation::factory()->for($this->sdr)->create();
    Message::factory()->for($conversation)->ai()->count(2)->create();

    $json = $this->getJson("/api/integrations/conversations/{$conversation->id}", integrationHeaders())->assertOk()->json();

    expect($json['ai_messages'])->toBe(['sent' => 2, 'limit' => 5, 'remaining' => 3])
        ->and($json['ai'])->toBe(['name' => 'Zeta', 'google_reviews_url' => 'https://exemplo.invalido/avaliacoes', 'business_hours' => 'de segunda a sábado, das 8h às 20h'])
        ->and($json['now'])->toBe('2026-10-19T14:32:00-03:00');
});

it('records ai messages past the limit and flags it instead of refusing', function () {
    config(['services.n8n.ai_message_limit' => 1]);
    $conversation = Conversation::factory()->for($this->sdr)->create();
    $inbound = Message::factory()->for($conversation)->create();
    Message::factory()->for($conversation)->ai()->create();

    $this->postJson("/api/integrations/conversations/{$conversation->id}/ai-messages", ['body' => 'Despedida', 'message_id' => $inbound->id], integrationHeaders())
        ->assertCreated()
        ->assertJsonPath('ai_messages.sent', 2)
        ->assertJsonPath('ai_messages.limit', 1)
        ->assertJsonPath('ai_messages.remaining', 0)
        ->assertJsonPath('ai_messages.limit_reached', true);

    expect($conversation->aiMessagesCount())->toBe(2);
});

it('counts only ai messages of the current conversation', function () {
    $contact = Contact::factory()->create();
    $previous = Conversation::factory()->for($contact)->closed()->create();
    Message::factory()->for($previous)->ai()->create();
    $conversation = Conversation::factory()->for($contact)->for($this->sdr)->create();
    Message::factory()->for($conversation)->create();
    Message::factory()->for($conversation)->outbound(User::factory()->create())->create();
    Message::factory()->for($conversation)->note()->create();
    Message::factory()->for($conversation)->ai()->count(2)->create();

    $this->getJson("/api/integrations/conversations/{$conversation->id}", integrationHeaders())
        ->assertOk()
        ->assertJsonPath('ai_messages.sent', 2);
});
