<?php

use App\Actions\Atendimento\CloseConversationByAi;
use App\Enums\MessageType;
use App\Events\ConversationClosedByAi;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\ClosingReason;
use App\Models\Conversation;
use App\Models\Stage;
use App\Support\AiClosingReasons;
use Illuminate\Support\Facades\Event;

beforeEach(function () {
    config(['services.n8n.closing_reasons' => ['price' => 'Preço', 'disrespect' => 'Desrespeito', 'no_reply' => 'Sem resposta', 'other' => 'Outro']]);
    $this->sdr = Stage::factory()->handledByAi()->create(['name' => 'SDR', 'position' => 0]);
    $this->human = Stage::factory()->create(['name' => 'ATENDIMENTO', 'position' => 1]);
    ClosingReason::factory()->create(['name' => 'Preço']);
    ClosingReason::factory()->create(['name' => 'Sem resposta']);
    $this->action = app(CloseConversationByAi::class);
});

it('closes with the reason, the note and the event, flagged for review', function () {
    Event::fake([ConversationClosedByAi::class]);
    $conversation = Conversation::factory()->for($this->sdr)->create(['unread_count' => 3, 'handed_off_at' => now()]);

    $this->action->handle($conversation, 'price', 'Lead: Ana (novo)\nMotivo: insistiu em preço baixo', 'Bela');

    $conversation->refresh();
    expect($conversation->isOpen())->toBeFalse()
        ->and($conversation->closed_by_ai)->toBeTrue()
        ->and($conversation->closed_by_user_id)->toBeNull()
        ->and($conversation->closingReason?->name)->toBe('Preço')
        ->and($conversation->summary)->toContain('insistiu em preço baixo')
        ->and($conversation->ai_closure_reviewed_at)->toBeNull()
        ->and($conversation->unread_count)->toBe(0)
        ->and($conversation->handed_off_at)->toBeNull()
        ->and($conversation->messages()->where('type', MessageType::Note)->value('sender_name'))->toBe('Bela')
        ->and($conversation->messages()->where('type', MessageType::Event)->value('body'))->toBe('Bela fechou a conversa: Preço');
    Event::assertDispatched(ConversationClosedByAi::class, fn ($e) => $e->conversationId === $conversation->id && $e->reasonName === 'Preço');
});

it('does not ask for review nor alert when closing for no reply', function () {
    Event::fake([ConversationClosedByAi::class]);
    $conversation = Conversation::factory()->for($this->sdr)->create();

    $this->action->handle($conversation, 'no_reply', 'Lead parou de responder', 'Bela', needsReview: false);

    expect($conversation->refresh()->ai_closure_reviewed_at)->not->toBeNull();
    Event::assertNotDispatched(ConversationClosedByAi::class);
});

it('refuses closed or human conversations, empty summary and bad reasons', function () {
    $closed = Conversation::factory()->for($this->sdr)->closed()->create();
    $human = Conversation::factory()->for($this->human)->create();
    $open = Conversation::factory()->for($this->sdr)->create();
    ClosingReason::query()->where('name', 'Sem resposta')->update(['is_active' => false]);

    expect(fn () => $this->action->handle($closed, 'price', 'x', 'Bela'))->toThrow(ConversationActionNotAllowed::class, 'A conversa não está com a IA')
        ->and(fn () => $this->action->handle($human, 'price', 'x', 'Bela'))->toThrow(ConversationActionNotAllowed::class, 'A conversa não está com a IA')
        ->and(fn () => $this->action->handle($open, 'price', '  ', 'Bela'))->toThrow(ConversationActionNotAllowed::class, 'Informe o resumo do atendimento')
        ->and(fn () => $this->action->handle($open, 'unknown', 'x', 'Bela'))->toThrow(ConversationActionNotAllowed::class, 'Motivo de fechamento desconhecido')
        ->and(fn () => $this->action->handle($open, 'disrespect', 'x', 'Bela'))->toThrow(ConversationActionNotAllowed::class, 'Motivo de fechamento desconhecido')
        ->and(fn () => $this->action->handle($open, 'no_reply', 'x', 'Bela'))->toThrow(ConversationActionNotAllowed::class, 'Motivo de fechamento inativo');
    expect($open->refresh()->isOpen())->toBeTrue();
});

it('exposes only the keys the AI may send through the API', function () {
    expect(AiClosingReasons::apiKeys())->toBe(['price', 'disrespect', 'other']);
});

it('refuses a summary longer than 2000 characters', function () {
    $conversation = Conversation::factory()->for($this->sdr)->create();

    expect(fn () => $this->action->handle($conversation, 'price', str_repeat('a', 2001), 'Bela'))
        ->toThrow(ConversationActionNotAllowed::class);
    expect($conversation->refresh()->isOpen())->toBeTrue();
});
