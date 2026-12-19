<?php

use App\Actions\Atendimento\RecordInboundMessage;
use App\Actions\Atendimento\RequestAiReply;
use App\Enums\MessageType;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Conversation;
use App\Models\Stage;
use App\Models\User;
use App\Services\N8n\N8nClient;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FakeN8nClient;

beforeEach(function () {
    Queue::fake();
    CarbonImmutable::setTestNow('2026-11-23 12:00:00');
    config(['services.n8n.ai_name' => 'Bela']);
    $this->n8n = new FakeN8nClient;
    app()->instance(N8nClient::class, $this->n8n);
    $this->user = User::factory()->create(['name' => 'Ana Atendente']);
    $this->sdr = Stage::factory()->handledByAi()->create();
    $this->conversation = Conversation::factory()->for($this->sdr)->withWindowOpen()->create();
    app(RecordInboundMessage::class)->handle($this->conversation, 'Primeira');
    $this->last = app(RecordInboundMessage::class)->handle($this->conversation, 'Segunda');
    $this->conversation->forceFill(['ai_reply_failed_at' => now()->subMinute()])->save();
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('calls the n8n with the last message of the lead, clears the mark and records it', function () {
    app(RequestAiReply::class)->handle($this->conversation, $this->user);

    $conversation = $this->conversation->fresh();
    expect($this->n8n->calls())->toBe([['conversation_id' => $conversation->id, 'message_id' => $this->last->id]])
        ->and($conversation->ai_reply_requested_at?->toDateTimeString())->toBe('2026-11-23 12:00:00')
        ->and($conversation->ai_reply_failed_at)->toBeNull()
        ->and($conversation->messages()->where('type', MessageType::Event)->latest('id')->value('body'))
        ->toBe('Ana Atendente pediu que a Bela respondesse');
});

it('refuses what does not apply', function (string $case, string $message) {
    match ($case) {
        'closed' => $this->conversation->forceFill(['closed_at' => now(), 'summary' => 'x'])->save(),
        'with the team' => $this->conversation->forceFill(['stage_id' => Stage::factory()->create()->id])->save(),
        'not waiting' => $this->conversation->forceFill(['awaiting_reply_since' => null])->save(),
        'window closed' => $this->conversation->forceFill(['last_inbound_at' => now()->subHours(25)])->save(),
        'asked a minute ago' => $this->conversation->forceFill(['ai_reply_requested_at' => now()->subMinute()])->save(),
    };

    expect(fn () => app(RequestAiReply::class)->handle($this->conversation, $this->user))
        ->toThrow(ConversationActionNotAllowed::class, $message);
    expect($this->n8n->calls())->toBe([]);
})->with([
    ['closed', 'A conversa já está fechada'],
    ['with the team', 'A conversa não está com a Bela'],
    ['not waiting', 'O lead não espera resposta'],
    ['window closed', 'A janela de 24 horas do WhatsApp está fechada'],
    ['asked a minute ago', 'A Bela já foi chamada; aguarde um pouco'],
]);

it('keeps the mark and says so when the n8n is unavailable', function () {
    $this->n8n->failing();

    expect(fn () => app(RequestAiReply::class)->handle($this->conversation, $this->user))
        ->toThrow(ConversationActionNotAllowed::class, 'Não foi possível chamar a Bela agora');

    $conversation = $this->conversation->fresh();
    expect($conversation->hasAiReplyFailure())->toBeTrue()
        ->and($conversation->ai_reply_requested_at?->toDateTimeString())->toBe('2026-11-23 12:00:00')
        ->and($conversation->messages()->where('type', MessageType::Event)->latest('id')->value('body'))
        ->toStartWith('Não foi possível chamar a Bela: ');
});
