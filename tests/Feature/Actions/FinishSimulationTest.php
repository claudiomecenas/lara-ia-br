<?php

use App\Actions\Atendimento\CloseConversationByAi;
use App\Actions\Atendimento\FinishSimulation;
use App\Actions\Atendimento\HandOffFromAi;
use App\Enums\MessageType;
use App\Enums\SimulationOutcome;
use App\Events\ConversationClosedByAi;
use App\Events\ConversationHandedOff;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\ClosingReason;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Simulation;
use App\Models\Stage;
use App\Models\User;
use App\Support\AiClosureCounter;
use Illuminate\Support\Facades\Event;

beforeEach(function () {
    config(['services.n8n.closing_reasons' => ['price' => 'Preço', 'disrespect' => 'Desrespeito', 'no_reply' => 'Sem resposta', 'other' => 'Outro']]);
    $this->sdr = Stage::factory()->handledByAi()->create(['name' => 'SDR', 'position' => 0]);
    ClosingReason::factory()->create(['name' => 'Preço']);
    ClosingReason::factory()->create(['name' => 'Outro']);
    $this->simulation = fn (array $attributes = []) => Simulation::factory()->create([
        'conversation_id' => Conversation::factory()->simulation()->for($this->sdr)->for(Contact::factory()->simulation()),
        ...$attributes,
    ]);
    $this->action = app(FinishSimulation::class);
});

it('finishes a simulation as abandoned and closes the conversation', function () {
    $simulation = ($this->simulation)();
    $conversation = $simulation->conversation;
    $conversation->forceFill(['unread_count' => 2])->save();
    $conversation->messages()->create(['type' => MessageType::Ai, 'kind' => 'text', 'user_id' => null, 'sender_name' => 'Zeta', 'body' => 'Oi!', 'wamid' => null, 'media_path' => null, 'media_mime' => null, 'meta' => null]);
    $conversation->messages()->create(['type' => MessageType::Ai, 'kind' => 'text', 'user_id' => null, 'sender_name' => 'Zeta', 'body' => 'Para onde?', 'wamid' => null, 'media_path' => null, 'media_mime' => null, 'meta' => null]);
    $ana = User::factory()->create(['name' => 'Ana']);

    $result = $this->action->handle($simulation, SimulationOutcome::Abandoned, by: $ana);

    expect($result->outcome)->toBe(SimulationOutcome::Abandoned)
        ->and($result->closing_reason)->toBeNull()
        ->and($result->ai_messages)->toBe(2)
        ->and($result->finished_at)->not->toBeNull()
        ->and($simulation->refresh()->outcome)->toBe(SimulationOutcome::Abandoned);

    $conversation = Conversation::withSimulations()->findOrFail($conversation->id);
    expect($conversation->isOpen())->toBeFalse()
        ->and($conversation->closingReason?->name)->toBe('Outro')
        ->and($conversation->summary)->toBe('Simulação encerrada por Ana')
        ->and($conversation->closed_by_user_id)->toBe($ana->id)
        ->and($conversation->closed_by_ai)->toBeFalse()
        ->and($conversation->unread_count)->toBe(0)
        ->and($conversation->messages()->where('type', MessageType::Event)->latest('id')->value('body'))->toBe('Simulação encerrada');
});

it('says the simulation was abandoned when nobody closed it', function () {
    $simulation = ($this->simulation)();

    $this->action->handle($simulation, SimulationOutcome::Abandoned);

    $conversation = Conversation::withSimulations()->findOrFail($simulation->conversation_id);
    expect($conversation->summary)->toBe('Simulação abandonada')
        ->and($conversation->closed_by_user_id)->toBeNull();
});

it('keeps an already closed conversation as it is when abandoning', function () {
    $simulation = ($this->simulation)();
    Conversation::withSimulations()->findOrFail($simulation->conversation_id)
        ->forceFill(['closed_at' => now(), 'summary' => 'Fechada antes'])->save();

    $this->action->handle($simulation, SimulationOutcome::Abandoned);

    expect(Conversation::withSimulations()->findOrFail($simulation->conversation_id)->summary)->toBe('Fechada antes')
        ->and($simulation->refresh()->outcome)->toBe(SimulationOutcome::Abandoned);
});

it('finishes with handoff when the ai hands off a simulation', function () {
    Event::fake([ConversationHandedOff::class]);
    $simulation = ($this->simulation)();
    Stage::factory()->create(['handled_by_ai' => false, 'position' => 2]);

    app(HandOffFromAi::class)->handle($simulation->conversation, 'Lead: Ana (novo)', 'Zeta');

    expect($simulation->refresh()->outcome)->toBe(SimulationOutcome::Handoff)
        ->and($simulation->closing_reason)->toBeNull()
        ->and($simulation->finished_at)->not->toBeNull();
    Event::assertNotDispatched(ConversationHandedOff::class);
});

it('finishes with closed and the reason when the ai closes a simulation', function () {
    Event::fake([ConversationClosedByAi::class]);
    $simulation = ($this->simulation)();

    app(CloseConversationByAi::class)->handle($simulation->conversation, 'price', 'Lead: Ana (novo)', 'Zeta');

    $conversation = Conversation::withSimulations()->findOrFail($simulation->conversation_id);
    expect($simulation->refresh()->outcome)->toBe(SimulationOutcome::Closed)
        ->and($simulation->closing_reason)->toBe('Preço')
        ->and($conversation->closed_by_ai)->toBeTrue()
        ->and($conversation->ai_closure_reviewed_at)->toBeNull()
        ->and(AiClosureCounter::count())->toBe(0);
    Event::assertNotDispatched(ConversationClosedByAi::class);
});

it('refuses to finish twice', function () {
    $simulation = ($this->simulation)();
    $this->action->handle($simulation, SimulationOutcome::Abandoned);

    expect(fn () => $this->action->handle($simulation, SimulationOutcome::Abandoned))
        ->toThrow(ConversationActionNotAllowed::class, 'A simulação já terminou');
});

it('refuses to finish twice even with a stale model', function () {
    $simulation = ($this->simulation)();
    $stale = Simulation::query()->findOrFail($simulation->id);
    $this->action->handle($simulation, SimulationOutcome::Abandoned);

    expect(fn () => $this->action->handle($stale, SimulationOutcome::Handoff))
        ->toThrow(ConversationActionNotAllowed::class, 'A simulação já terminou');
    expect($simulation->refresh()->outcome)->toBe(SimulationOutcome::Abandoned);
});

it('keeps alerting the team for real conversations', function () {
    Event::fake([ConversationHandedOff::class, ConversationClosedByAi::class]);
    Stage::factory()->create(['handled_by_ai' => false, 'position' => 2]);
    $handed = Conversation::factory()->for($this->sdr)->create();
    $closed = Conversation::factory()->for($this->sdr)->create();

    app(HandOffFromAi::class)->handle($handed, 'Lead: Ana (novo)', 'Zeta');
    app(CloseConversationByAi::class)->handle($closed, 'price', 'Lead: Bia (novo)', 'Zeta');

    Event::assertDispatched(ConversationHandedOff::class, fn ($e) => $e->conversationId === $handed->id);
    Event::assertDispatched(ConversationClosedByAi::class, fn ($e) => $e->conversationId === $closed->id);
    expect(Simulation::query()->count())->toBe(0)
        ->and(AiClosureCounter::count())->toBe(1);
});
