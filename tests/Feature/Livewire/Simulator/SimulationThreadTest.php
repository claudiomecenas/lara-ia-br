<?php

use App\Actions\Atendimento\AddConversationNote;
use App\Actions\Atendimento\FinishSimulation;
use App\Actions\Atendimento\HandOffFromAi;
use App\Actions\Atendimento\RecordAiMessage;
use App\Actions\Atendimento\StartSimulation;
use App\Enums\MessageType;
use App\Enums\SimulationMode;
use App\Enums\SimulationOutcome;
use App\Enums\SimulationVerdict;
use App\Filament\Resources\Simulations\Schemas\SimulationInfolist;
use App\Filament\Resources\Simulations\SimulationResource;
use App\Livewire\Simulator\SimulationThread;
use App\Models\ClosingReason;
use App\Models\Message;
use App\Models\Simulation;
use App\Models\Stage;
use App\Models\User;
use App\Services\LaraTransfer\LaraTransferClient;
use App\Services\N8n\N8nClient;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\FakeLaraTransferClient;
use Tests\Support\FakeN8nClient;

beforeEach(function () {
    $this->me = loginAsAttendant();
    $this->n8n = new FakeN8nClient;
    app()->instance(N8nClient::class, $this->n8n);
    app()->instance(LaraTransferClient::class, new FakeLaraTransferClient);
    Stage::factory()->create(['name' => 'SDR', 'handled_by_ai' => true, 'position' => 0]);
    Stage::factory()->create(['name' => 'Atendimento', 'handled_by_ai' => false, 'position' => 1]);
    ClosingReason::factory()->create(['name' => 'Outro']);
    $this->simulation = app(StartSimulation::class)->handle($this->me, SimulationMode::New);
});

function simulationThread(Simulation $simulation): Testable
{
    return Livewire::test(SimulationThread::class, ['simulationId' => $simulation->id]);
}

it('shows the context sidebar', function () {
    simulationThread($this->simulation)
        ->assertSee('Contexto')
        ->assertSee('Lead novo')
        ->assertSee('Mensagens da Bela: 0 de 30')
        ->assertSee('SDR');
});

it('sends a message and shows typing until the ai replies', function () {
    $component = simulationThread($this->simulation)
        ->set('body', 'Oi, quero um transfer para o aeroporto')
        ->call('send')
        ->assertHasNoErrors()
        ->assertSet('body', '')
        ->assertSee('Oi, quero um transfer para o aeroporto')
        ->assertSee('Bela está digitando…');

    $conversation = $this->simulation->conversation;
    $inbound = $conversation->messages()->where('type', MessageType::Inbound)->sole();
    expect($this->n8n->calls())->toBe([['conversation_id' => $conversation->id, 'message_id' => $inbound->id]])
        ->and($component->instance()->isTyping())->toBeTrue();

    app(RecordAiMessage::class)->handle($conversation, 'Olá! Para qual aeroporto?', 'Bela');

    $component->dispatch('echo-private:atendimento,.conversation.changed', ['conversation_id' => $conversation->id])
        ->assertSee('Olá! Para qual aeroporto?')
        ->assertDontSee('Bela está digitando…')
        ->assertSee('Mensagens da Bela: 1 de 30');

    expect($component->instance()->isTyping())->toBeFalse();
});

it('ignores changes of other conversations', function () {
    $component = simulationThread($this->simulation);
    app(RecordAiMessage::class)->handle($this->simulation->conversation, 'Mensagem nova', 'Bela');

    $component->dispatch('echo-private:atendimento,.conversation.changed', ['conversation_id' => 999999])
        ->assertDontSee('Mensagem nova');
});

it('shows the timeout notice after 60 seconds', function () {
    $component = simulationThread($this->simulation)
        ->set('body', 'Alguém aí?')
        ->call('send')
        ->assertSee('Bela está digitando…');

    $this->travel(61)->seconds();

    $component->call('$refresh')
        ->assertDontSee('Bela está digitando…')
        ->assertSee('A Bela não respondeu desta vez (veja a execução no n8n)');

    expect($component->instance()->timedOut())->toBeTrue();
});

it('shows the n8n failure as a notification', function () {
    app()->instance(N8nClient::class, (new FakeN8nClient)->failing());

    simulationThread($this->simulation)
        ->set('body', 'Oi')
        ->call('send')
        ->assertNotified('Não foi possível acionar a Bela')
        ->assertSet('body', '');

    expect($this->simulation->conversation->messages()->where('type', MessageType::Inbound)->count())->toBe(1);
});

it('keeps the text when the message was not recorded', function () {
    $this->simulation->forceFill(['outcome' => SimulationOutcome::Abandoned])->save();

    simulationThread($this->simulation)
        ->set('body', 'Oi')
        ->call('send')
        ->assertNotified('A simulação já terminou')
        ->assertSet('body', 'Oi');
});

it('puts the lead on the right and the bela on the left', function () {
    $conversation = $this->simulation->conversation;
    $conversation->messages()->create(['type' => MessageType::Inbound, 'kind' => 'text', 'user_id' => null, 'sender_name' => null, 'body' => 'Quero um transfer', 'wamid' => null, 'media_path' => null, 'media_mime' => null, 'meta' => null]);
    app(RecordAiMessage::class)->handle($conversation, 'Para qual destino?', 'Bela');

    simulationThread($this->simulation)
        ->assertSeeHtmlInOrder(['class="flex justify-end" data-side="lead"', 'Lead', 'Quero um transfer'])
        ->assertSeeHtmlInOrder(['class="flex justify-start" data-side="bela"', 'Bela', 'Para qual destino?'])
        ->assertDontSeeHtml('bg-emerald-50');
});

it('locks the thread and asks for the verdict after the ai hands off', function () {
    $component = simulationThread($this->simulation)->assertSeeHtml('wire:model="body"');

    app(HandOffFromAi::class)->handle($this->simulation->conversation, 'Lead quer transfer GRU para Centro amanhã', 'Bela');

    $component->dispatch('echo-private:atendimento,.conversation.changed', ['conversation_id' => $this->simulation->conversation_id])
        ->assertDontSeeHtml('wire:model="body"')
        ->assertSee('Transferida')
        ->assertSee('Lead quer transfer GRU para Centro amanhã')
        ->assertSee('A Bela se comportou bem?');
});

it('finishes and evaluates from the thread', function () {
    $component = simulationThread($this->simulation)
        ->assertSee('Encerrar teste')
        ->call('finish')
        ->assertDontSee('Encerrar teste')
        ->assertSee('Abandonada')
        ->assertSee('A Bela se comportou bem?');

    expect($this->simulation->refresh()->outcome)->toBe(SimulationOutcome::Abandoned);

    $component->set('verdict', 'wrong')
        ->set('comment', 'Esqueceu de perguntar o número de passageiros')
        ->call('evaluate')
        ->assertHasNoErrors()
        ->assertDontSee('A Bela se comportou bem?')
        ->assertSee('Errou')
        ->assertSee('Nova simulação')
        ->assertSeeHtml('href="'.SimulationResource::getUrl().'"');

    $simulation = $this->simulation->refresh();
    expect($simulation->verdict)->toBe(SimulationVerdict::Wrong)
        ->and($simulation->comment)->toBe('Esqueceu de perguntar o número de passageiros');
});

it('requires a verdict', function () {
    simulationThread($this->simulation)
        ->call('finish')
        ->call('evaluate')
        ->assertHasErrors('verdict');

    expect($this->simulation->refresh()->verdict)->toBeNull();
});

it('asks for a new simulation after the evaluation', function () {
    simulationThread($this->simulation)
        ->call('finish')
        ->set('verdict', 'ok')
        ->call('evaluate')
        ->call('newSimulation')
        ->assertDispatched('simulation-new');
});

it('shows the simulation read only to someone else', function () {
    $this->actingAs(User::factory()->create());

    simulationThread($this->simulation)
        ->assertDontSeeHtml('wire:model="body"')
        ->call('finish')
        ->assertForbidden();

    expect($this->simulation->refresh()->isOpen())->toBeTrue();
});

it('hides the evaluation form from someone else', function () {
    app(FinishSimulation::class)->handle($this->simulation, SimulationOutcome::Abandoned);
    $this->actingAs(User::factory()->create());

    simulationThread($this->simulation)->assertDontSee('A Bela se comportou bem?');
});

it('a note written in the simulator is a team note, not a lead message', function () {
    $conversation = $this->simulation->conversation;

    simulationThread($this->simulation)
        ->assertSeeHtml('data-note-tab="note"')
        ->set('noteMode', true)
        ->set('body', 'Pergunte primeiro a data da viagem')
        ->call('send')
        ->assertHasNoErrors()
        ->assertSet('body', '')
        ->assertSet('noteMode', false)
        ->assertSeeHtml('data-note="team"')
        ->assertSee('Pergunte primeiro a data da viagem');

    $note = $conversation->messages()->where('type', MessageType::Note)->sole();
    expect($note->isTeamNote())->toBeTrue()
        ->and($note->user_id)->toBe($this->me->id)
        ->and($conversation->messages()->where('type', MessageType::Inbound)->count())->toBe(0)
        ->and($this->n8n->calls())->toBe([]);
});

it('hints that the note is guidance for the AI', function () {
    simulationThread($this->simulation)->assertSee('Orientação para a Bela')->assertSee('Orientação para a Bela — só a equipe vê')->assertSee('Como o lead');
});

it('the simulated conversation shows the team notes but not the note of the AI', function () {
    $conversation = $this->simulation->conversation;
    app(AddConversationNote::class)->handle($conversation, $this->me, 'Oriente sobre bagagem');
    Message::factory()->for($conversation)->note()->create(['body' => 'Resumo interno da Bela']);

    simulationThread($this->simulation)
        ->assertSeeHtml('data-note="team"')
        ->assertSee('Oriente sobre bagagem')
        ->assertDontSeeHtml('data-note="ai"')
        ->assertSeeHtml('Resumo interno da Bela'); // only in the sidebar
});

it('the note of the AI is still hers when a newer team note exists', function () {
    $conversation = $this->simulation->conversation;
    Message::factory()->for($conversation)->note()->create(['body' => 'Resumo interno da Bela']);
    app(AddConversationNote::class)->handle($conversation, $this->me, 'Orientação mais nova');

    $component = simulationThread($this->simulation);

    expect($component->instance()->context()['note'])->toBe('Resumo interno da Bela');
    expect(SimulationInfolist::note($this->simulation))->toBe('Resumo interno da Bela');
});

it('the note of the AI is never the email alert', function () {
    $conversation = $this->simulation->conversation;
    Message::factory()->for($conversation)->note()->create(['body' => 'Resumo interno da Bela']);
    Message::factory()->for($conversation)->note()->create(['body' => 'Alerta de e-mail', 'meta' => ['note' => Message::NOTE_EMAIL_ALERT]]);

    $component = simulationThread($this->simulation);

    expect($component->instance()->context()['note'])->toBe('Resumo interno da Bela')
        ->and(SimulationInfolist::note($this->simulation))->toBe('Resumo interno da Bela');
});

it('offers no note toggle once the simulation is finished and refuses the note', function () {
    $this->simulation->forceFill(['outcome' => SimulationOutcome::Abandoned])->save();
    $this->simulation->conversation->forceFill(['closed_at' => now()])->save();

    simulationThread($this->simulation)
        ->assertDontSeeHtml('data-note-tab')
        ->set('noteMode', true)
        ->set('body', 'Tarde demais')
        ->call('send')
        ->assertNotified();

    expect($this->simulation->conversation->messages()->where('type', MessageType::Note)->count())->toBe(0);
});

it('keeps showing typing and then the timeout when a team note follows the lead message', function () {
    $component = simulationThread($this->simulation)
        ->set('body', 'Alguém aí?')
        ->call('send')
        ->set('noteMode', true)
        ->set('body', 'Ofereça a van executiva')
        ->call('send')
        ->assertSee('Ofereça a van executiva')
        ->assertSee('Bela está digitando…');

    expect($component->instance()->isTyping())->toBeTrue();

    $this->travel(61)->seconds();

    $component->call('$refresh')->assertSee('A Bela não respondeu desta vez (veja a execução no n8n)');

    expect($component->instance()->timedOut())->toBeTrue();
});

it('caps the note at the length the action accepts', function () {
    simulationThread($this->simulation)
        ->set('noteMode', true)
        ->set('body', str_repeat('a', AddConversationNote::MAX_LENGTH + 1))
        ->call('send')
        ->assertHasErrors(['body' => 'max'])
        ->assertSee('A nota pode ter no máximo 2.000 caracteres.');

    expect($this->simulation->conversation->messages()->where('type', MessageType::Note)->count())->toBe(0);
});

it('a note written in the simulator is guidance for the AI', function () {
    simulationThread($this->simulation)
        ->set('noteMode', true)
        ->set('body', 'Pergunte a data da viagem')
        ->call('send');

    expect($this->simulation->conversation->messages()->where('type', MessageType::Note)->sole()->isAiGuidance())->toBeTrue();
});
