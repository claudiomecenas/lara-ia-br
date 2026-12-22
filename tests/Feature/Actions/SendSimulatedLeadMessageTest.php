<?php

use App\Actions\Atendimento\SendSimulatedLeadMessage;
use App\Enums\MessageType;
use App\Enums\SimulationOutcome;
use App\Events\MessageReceived;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Simulation;
use App\Models\Stage;
use App\Models\Tenant;
use App\Services\N8n\N8nClient;
use Illuminate\Support\Facades\Event;
use Tests\Support\FakeN8nClient;

beforeEach(function () {
    $this->n8n = new FakeN8nClient;
    app()->instance(N8nClient::class, $this->n8n);
    $this->ai = Stage::factory()->handledByAi()->create();
    $this->simulation = Simulation::factory()->create([
        'conversation_id' => Conversation::factory()->simulation()->for($this->ai)->for(Contact::factory()->simulation()),
    ]);
    $this->action = app(SendSimulatedLeadMessage::class);
});

it('records the lead message and triggers n8n', function () {
    Event::fake([MessageReceived::class]);

    $message = $this->action->handle($this->simulation, '  Olá, quero um orçamento  ');

    expect($message->type)->toBe(MessageType::Inbound)
        ->and($message->body)->toBe('Olá, quero um orçamento')
        ->and($message->wamid)->toBeNull()
        ->and($message->conversation_id)->toBe($this->simulation->conversation_id)
        ->and($this->n8n->calls())->toBe([['conversation_id' => $this->simulation->conversation_id, 'message_id' => $message->id]]);
    Event::assertNotDispatched(MessageReceived::class);
});

it('stays silent when the simulated conversation was handed off', function () {
    Event::fake([MessageReceived::class]);
    $human = Stage::factory()->create();
    $this->simulation->conversation->forceFill(['stage_id' => $human->id])->save();

    $this->action->handle($this->simulation->refresh(), 'Ainda estou aqui');

    Event::assertNotDispatched(MessageReceived::class);
});

it('accepts two messages in a row', function () {
    $first = $this->action->handle($this->simulation, 'Oi');
    $second = $this->action->handle($this->simulation, 'Tudo bem?');

    expect($this->n8n->calls())->toHaveCount(2)
        ->and($this->n8n->calls()[1]['message_id'])->toBe($second->id)
        ->and($first->id)->not->toBe($second->id)
        ->and($this->simulation->conversation->messages()->where('type', MessageType::Inbound)->count())->toBe(2);
});

it('refuses after the simulation finished', function () {
    $this->simulation->update(['outcome' => SimulationOutcome::Abandoned, 'finished_at' => now()]);

    expect(fn () => $this->action->handle($this->simulation, 'Oi'))
        ->toThrow(ConversationActionNotAllowed::class, 'A simulação já terminou');
    expect($this->n8n->calls())->toBe([])
        ->and($this->simulation->conversation->messages()->where('type', MessageType::Inbound)->count())->toBe(0);
});

it('records an event and fails when n8n is down', function () {
    $this->n8n->failing();

    expect(fn () => $this->action->handle($this->simulation, 'Oi'))
        ->toThrow(ConversationActionNotAllowed::class, 'Não foi possível acionar a IA');

    $messages = $this->simulation->conversation->messages();
    expect((clone $messages)->where('type', MessageType::Inbound)->value('body'))->toBe('Oi')
        ->and((clone $messages)->where('type', MessageType::Event)->where('body', 'like', 'Não foi possível acionar a IA:%')->value('body'))
        ->toBe('Não foi possível acionar a IA: n8n indisponível (fake)');
});

it('refuses an empty or too long message', function (string $body) {
    expect(fn () => $this->action->handle($this->simulation, $body))
        ->toThrow(ConversationActionNotAllowed::class);
    expect($this->n8n->calls())->toBe([])
        ->and($this->simulation->conversation->messages()->where('type', MessageType::Inbound)->count())->toBe(0);
})->with(['empty' => '   ', 'too long' => str_repeat('a', 4001)]);

it('refuses at the monthly cap, saying which cap, and records nothing', function () {
    $company = Tenant::query()->findOrFail('principal');
    setAiCap($company, 10);
    setAiUsage($company, 10);

    expect(fn () => $this->action->handle($this->simulation, 'Oi'))
        ->toThrow(ConversationActionNotAllowed::class, 'A IA atingiu o teto mensal de 10 mensagens');
    expect($this->n8n->calls())->toBe([])
        ->and($this->simulation->conversation->messages()->where('type', MessageType::Inbound)->count())->toBe(0);
});
