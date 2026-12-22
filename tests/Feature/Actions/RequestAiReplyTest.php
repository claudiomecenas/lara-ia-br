<?php

use App\Actions\Atendimento\RecordInboundMessage;
use App\Actions\Atendimento\RequestAiReply;
use App\Enums\DeliveryStatus;
use App\Enums\MessageType;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Jobs\DeliverWhatsappMessage;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Models\User;
use App\Models\WhatsappNumber;
use App\Services\N8n\N8nClient;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FakeN8nClient;

beforeEach(function () {
    Queue::fake();
    CarbonImmutable::setTestNow('2026-11-23 12:00:00');
    useAiConfiguration(['name' => 'Zeta']);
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
        ->toBe('Ana Atendente pediu que a IA respondesse');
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
    ['with the team', 'A conversa não está com a IA'],
    ['not waiting', 'O lead não espera resposta'],
    ['window closed', 'A janela de 24 horas do WhatsApp está fechada'],
    ['asked a minute ago', 'A IA já foi chamada; aguarde um pouco'],
]);

it('does not call the n8n while the AI is stopped', function (string $case, string $message) {
    match ($case) {
        'off' => turnAiOff(),
        'at the cap' => [setAiCap(tenant(), 10), setAiUsage(tenant(), 10)],
    };

    expect(fn () => app(RequestAiReply::class)->handle($this->conversation, $this->user))
        ->toThrow(ConversationActionNotAllowed::class, $message);

    $conversation = $this->conversation->fresh();
    expect($this->n8n->calls())->toBe([])
        ->and($conversation->ai_reply_requested_at)->toBeNull()
        ->and($conversation->hasAiReplyFailure())->toBeTrue();
})->with([
    ['off', 'A IA está desligada; responda pela equipe'],
    ['at the cap', 'A IA chegou ao teto do mês; responda pela equipe'],
]);

it('keeps the mark and says so when the n8n is unavailable', function () {
    $this->n8n->failing();

    expect(fn () => app(RequestAiReply::class)->handle($this->conversation, $this->user))
        ->toThrow(ConversationActionNotAllowed::class, 'Não foi possível chamar a IA agora');

    $conversation = $this->conversation->fresh();
    expect($conversation->hasAiReplyFailure())->toBeTrue()
        ->and($conversation->ai_reply_requested_at?->toDateTimeString())->toBe('2026-11-23 12:00:00')
        ->and($conversation->messages()->where('type', MessageType::Event)->latest('id')->value('body'))
        ->toStartWith('Não foi possível chamar a IA: ');
});

describe('when the last reply of the AI did not go out', function () {
    beforeEach(function () {
        $this->number = WhatsappNumber::factory()->default()->create();
        $this->reply = Message::factory()->for($this->conversation)->ai('Zeta')->create(['delivery_status' => 'failed', 'delivery_error' => 'HTTP 503']);
    });

    it('sends that reply again without calling the n8n', function () {
        app(RequestAiReply::class)->handle($this->conversation, $this->user);

        $conversation = $this->conversation->fresh();
        expect($this->n8n->calls())->toBe([])
            ->and($this->reply->fresh()->delivery_status)->toBe(DeliveryStatus::Pending)
            ->and($conversation->ai_reply_requested_at?->toDateTimeString())->toBe('2026-11-23 12:00:00')
            ->and($conversation->ai_reply_failed_at)->toBeNull()
            ->and($conversation->awaiting_reply_since)->toBeNull()
            ->and($conversation->messages()->where('type', MessageType::Event)->latest('id')->value('body'))
            ->toBe('Ana Atendente pediu que a IA respondesse');
        Queue::assertPushed(DeliverWhatsappMessage::class, 1);
        Queue::assertPushed(DeliverWhatsappMessage::class, fn (DeliverWhatsappMessage $job): bool => $job->messageId === $this->reply->id);
    });

    it('sends that reply again while the AI is stopped, since it is not a new call', function () {
        turnAiOff();

        app(RequestAiReply::class)->handle($this->conversation, $this->user);

        expect($this->n8n->calls())->toBe([])
            ->and($this->reply->fresh()->delivery_status)->toBe(DeliveryStatus::Pending);
    });

    it('changes nothing when the reply cannot be sent', function () {
        $this->number->update(['is_active' => false]);

        expect(fn () => app(RequestAiReply::class)->handle($this->conversation, $this->user))
            ->toThrow(ConversationActionNotAllowed::class, 'Nenhum número do WhatsApp ativo');

        $conversation = $this->conversation->fresh();
        expect($conversation->hasAiReplyFailure())->toBeTrue()
            ->and($conversation->ai_reply_requested_at)->toBeNull()
            ->and($conversation->messages()->where('type', MessageType::Event)->exists())->toBeFalse()
            ->and($this->reply->fresh()->delivery_status)->toBe(DeliveryStatus::Failed);
        Queue::assertNothingPushed();
    });

    it('calls the n8n when a newer reply went out', function () {
        Message::factory()->for($this->conversation)->ai('Zeta')->create(['delivery_status' => 'sent']);

        app(RequestAiReply::class)->handle($this->conversation, $this->user);

        expect($this->n8n->calls())->toHaveCount(1)
            ->and($this->reply->fresh()->delivery_status)->toBe(DeliveryStatus::Failed);
        Queue::assertNotPushed(DeliverWhatsappMessage::class);
    });
});
