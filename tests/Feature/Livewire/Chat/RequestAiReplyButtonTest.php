<?php

use App\Enums\DeliveryStatus;
use App\Livewire\Chat\ConversationThread;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Models\WhatsappNumber;
use App\Services\N8n\N8nClient;
use App\Services\N8n\UnconfiguredN8nClient;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\Support\FakeN8nClient;

beforeEach(function () {
    Queue::fake();
    CarbonImmutable::setTestNow('2026-11-23 13:30:00');
    useAiConfiguration(['name' => 'Zeta']);
    loginAsAttendant();
    $this->n8n = new FakeN8nClient;
    app()->instance(N8nClient::class, $this->n8n);
    $this->sdr = Stage::factory()->handledByAi()->create();
    $this->waiting = fn (array $attributes = []) => Conversation::factory()->for($this->sdr)->withWindowOpen()
        ->awaitingReplySince(now()->subMinutes(10))->create($attributes);
    $this->thread = fn (Conversation $conversation) => Livewire::test(ConversationThread::class, ['conversationId' => $conversation->id]);
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('shows the button when the lead waits for the AI inside the window', function () {
    ($this->thread)(($this->waiting)())
        ->assertActionVisible('requestAiReply')
        ->assertSee('Fazer a IA responder')
        ->assertDontSee('Fazer a Zeta responder');
});

it('hides the button when it cannot work', function (string $case) {
    $conversation = match ($case) {
        'not waiting' => ($this->waiting)(['awaiting_reply_since' => null]),
        'window closed' => ($this->waiting)(['last_inbound_at' => now()->subHours(25)]),
        'never wrote' => ($this->waiting)(['last_inbound_at' => null]),
        'with the team' => Conversation::factory()->withWindowOpen()->awaitingReplySince(now()->subMinutes(10))->create(),
        'n8n not configured' => tap(($this->waiting)(), fn () => app()->instance(N8nClient::class, new UnconfiguredN8nClient)),
    };

    ($this->thread)($conversation)->assertActionHidden('requestAiReply');
})->with(['not waiting', 'window closed', 'never wrote', 'with the team', 'n8n not configured']);

it('asks the n8n when clicked', function () {
    $conversation = ($this->waiting)();
    $message = Message::factory()->for($conversation)->create(['type' => 'inbound']);

    ($this->thread)($conversation)->callAction('requestAiReply')->assertNotified('A IA foi chamada');

    expect($this->n8n->calls())->toBe([['conversation_id' => $conversation->id, 'message_id' => $message->id]]);
});

it('shows the failure banner only while the conversation is marked', function () {
    ($this->thread)(($this->waiting)(['ai_reply_failed_at' => now()->subMinutes(2)]))
        ->assertSee('A IA não respondeu desde 10h20');

    ($this->thread)(($this->waiting)())->assertDontSee('não respondeu desde');

    ($this->thread)(($this->waiting)(['awaiting_reply_since' => now()->subHours(20), 'ai_reply_failed_at' => now()->subHours(19)]))
        ->assertSee('A IA não respondeu desde 22/11 às 14h30');
});

it('sends a failed reply again when clicked, without asking the n8n', function () {
    WhatsappNumber::factory()->default()->create();
    $conversation = ($this->waiting)();
    Message::factory()->for($conversation)->create();
    $reply = Message::factory()->for($conversation)->ai('Zeta')->create(['delivery_status' => 'failed']);

    ($this->thread)($conversation)
        ->assertActionVisible('requestAiReply')
        ->callAction('requestAiReply')
        ->assertNotified('A IA foi chamada')
        ->assertActionHidden('requestAiReply');

    expect($this->n8n->calls())->toBe([])
        ->and($reply->fresh()->delivery_status)->toBe(DeliveryStatus::Pending);
});
