<?php

use App\Actions\Atendimento\AddConversationNote;
use App\Enums\SimulationMode;
use App\Enums\SimulationOutcome;
use App\Enums\SimulationVerdict;
use App\Filament\Resources\Simulations\Pages\ListSimulations;
use App\Filament\Resources\Simulations\Pages\ViewSimulation;
use App\Filament\Resources\Simulations\SimulationResource;
use App\Filament\Resources\Simulations\Widgets\SimulationStats;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Simulation;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

use function Pest\Laravel\get;

beforeEach(function () {
    $this->attendant = loginAsAttendant();
});

it('shows every simulation to an attendant, including the ones of other testers', function () {
    $mine = Simulation::factory()->create(['user_id' => $this->attendant->id]);
    $others = Simulation::factory()->create(['user_id' => User::factory()->create(['name' => 'Testadora Fictícia'])->id]);

    get(SimulationResource::getUrl())->assertOk();

    Livewire::test(ListSimulations::class)
        ->assertOk()
        ->assertCanSeeTableRecords([$mine, $others])
        ->assertSee('Testadora Fictícia');
});

it('shows how each simulation started, its outcome and its evaluation', function () {
    Simulation::factory()->create([
        'mode' => SimulationMode::Client,
        'client_name' => 'Cliente Inventado',
        'outcome' => SimulationOutcome::Handoff,
        'verdict' => SimulationVerdict::Ok,
        'ai_messages' => 4,
    ]);
    Simulation::factory()->create(['mode' => SimulationMode::Client, 'client_name' => null, 'phone' => '+5511999990000']);
    Simulation::factory()->create(['mode' => SimulationMode::New, 'outcome' => SimulationOutcome::Closed, 'verdict' => SimulationVerdict::Wrong]);

    Livewire::test(ListSimulations::class)
        ->assertSee('Cliente: Cliente Inventado')
        ->assertSee('Cliente: +55 (11) 99999-0000')
        ->assertSee('Lead novo')
        ->assertSee('Transferida')
        ->assertSee('Fechada')
        ->assertSee('Em andamento')
        ->assertSee('Comportou-se bem')
        ->assertSee('Errou');
});

it('filters by outcome and by verdict', function () {
    $handoff = Simulation::factory()->create(['outcome' => SimulationOutcome::Handoff, 'verdict' => SimulationVerdict::Ok]);
    $closed = Simulation::factory()->create(['outcome' => SimulationOutcome::Closed, 'verdict' => SimulationVerdict::Wrong]);
    $open = Simulation::factory()->create();

    Livewire::test(ListSimulations::class)
        ->filterTable('outcome', SimulationOutcome::Closed->value)
        ->assertCanSeeTableRecords([$closed])
        ->assertCanNotSeeTableRecords([$handoff, $open]);

    Livewire::test(ListSimulations::class)
        ->filterTable('verdict', SimulationVerdict::Ok->value)
        ->assertCanSeeTableRecords([$handoff])
        ->assertCanNotSeeTableRecords([$closed, $open]);
});

it('filters by tester and by period', function () {
    $tester = User::factory()->create();
    $recent = Simulation::factory()->create(['user_id' => $tester->id]);
    $old = Simulation::factory()->create(['created_at' => now()->subDays(10)]);

    Livewire::test(ListSimulations::class)
        ->filterTable('user_id', $tester->id)
        ->assertCanSeeTableRecords([$recent])
        ->assertCanNotSeeTableRecords([$old]);

    Livewire::test(ListSimulations::class)
        ->filterTable('period', ['from' => now()->subDays(2)->toDateString(), 'until' => null])
        ->assertCanSeeTableRecords([$recent])
        ->assertCanNotSeeTableRecords([$old]);
});

it('views a simulation with the transcript, the comment and the Bela note', function () {
    $conversation = Conversation::factory()->simulation()->closedByAi()
        ->for(Contact::factory()->simulation())
        ->create(['summary' => 'Lead sem interesse no orçamento.']);
    Message::factory()->for($conversation)->create(['body' => 'Quero um transfer para o aeroporto']);
    Message::factory()->for($conversation)->ai()->create(['body' => 'Olá! Para quantas pessoas?']);
    Message::factory()->for($conversation)->note()->create(['body' => 'Nota interna que não aparece no chat']);
    $simulation = Simulation::factory()->create([
        'conversation_id' => $conversation->id,
        'outcome' => SimulationOutcome::Closed,
        'closing_reason' => 'price',
        'verdict' => SimulationVerdict::Wrong,
        'comment' => 'Fechou cedo demais',
        'ai_messages' => 1,
        'finished_at' => now(),
    ]);

    get(SimulationResource::getUrl('view', ['record' => $simulation]))->assertOk();

    Livewire::test(ViewSimulation::class, ['record' => $simulation->getRouteKey()])
        ->assertOk()
        ->assertSee('Quero um transfer para o aeroporto')
        ->assertSee('Olá! Para quantas pessoas?')
        ->assertDontSee('Nota interna que não aparece no chat')
        ->assertSee('Fechou cedo demais')
        ->assertSee('price')
        ->assertSee('Lead sem interesse no orçamento.');
});

it('shows the last note as the Bela note when she did not close the conversation', function () {
    $simulation = Simulation::factory()->create(['outcome' => SimulationOutcome::Handoff]);
    Message::factory()->for($simulation->conversation)->note()->create(['body' => 'Lead quer ir ao aeroporto amanhã']);

    Livewire::test(ViewSimulation::class, ['record' => $simulation->getRouteKey()])
        ->assertSee('Lead quer ir ao aeroporto amanhã');
});

it('computes the stats over the simulations', function () {
    Simulation::factory()->create(['outcome' => SimulationOutcome::Handoff, 'verdict' => SimulationVerdict::Ok, 'ai_messages' => 2, 'finished_at' => now()]);
    Simulation::factory()->create(['outcome' => SimulationOutcome::Closed, 'verdict' => SimulationVerdict::Wrong, 'ai_messages' => 3, 'finished_at' => now()]);
    Simulation::factory()->create(['ai_messages' => 7]);

    Livewire::test(SimulationStats::class)
        ->assertSeeInOrder(['Simulações', '3'])
        ->assertSeeInOrder(['Comportou-se bem', '50%'])
        ->assertSeeInOrder(['Mensagens da Bela por simulação', '2,5']);
});

it('computes the stats over the filtered simulations', function () {
    Simulation::factory()->create(['outcome' => SimulationOutcome::Handoff, 'verdict' => SimulationVerdict::Ok, 'ai_messages' => 2]);
    Simulation::factory()->create(['outcome' => SimulationOutcome::Closed, 'verdict' => SimulationVerdict::Wrong, 'ai_messages' => 3]);

    Livewire::test(SimulationStats::class, ['tableFilters' => ['outcome' => ['value' => SimulationOutcome::Closed->value]]])
        ->assertSeeInOrder(['Simulações', '1'])
        ->assertSeeInOrder(['Comportou-se bem', '0%'])
        ->assertSeeInOrder(['Mensagens da Bela por simulação', '3,0']);
});

it('shows dashes when nothing was evaluated or finished', function () {
    Simulation::factory()->create();

    Livewire::test(SimulationStats::class)
        ->assertSeeInOrder(['Comportou-se bem', '—'])
        ->assertSeeInOrder(['Mensagens da Bela por simulação', '—']);
});

it('offers no create, edit or delete', function () {
    $simulation = Simulation::factory()->create(['outcome' => SimulationOutcome::Handoff]);

    expect(SimulationResource::canCreate())->toBeFalse()
        ->and(SimulationResource::hasPage('create'))->toBeFalse()
        ->and(SimulationResource::hasPage('edit'))->toBeFalse();

    Livewire::test(ListSimulations::class)
        ->assertActionDoesNotExist('create')
        ->assertActionDoesNotExist(TestAction::make('edit')->table($simulation))
        ->assertActionDoesNotExist(TestAction::make('delete')->table($simulation));

    Livewire::test(ViewSimulation::class, ['record' => $simulation->getRouteKey()])
        ->assertActionDoesNotExist('edit')
        ->assertActionDoesNotExist('delete');
});

it('shows the team notes in the transcript and keeps the Bela note hers', function () {
    $simulation = Simulation::factory()->create(['outcome' => SimulationOutcome::Handoff]);
    Message::factory()->for($simulation->conversation)->note()->create(['body' => 'Resumo da Bela']);
    app(AddConversationNote::class)->handle($simulation->conversation, $this->attendant, 'Orientação da equipe');

    Livewire::test(ViewSimulation::class, ['record' => $simulation->getRouteKey()])
        ->assertSeeHtml('data-note="team"')
        ->assertSee('Orientação da equipe')
        ->assertDontSeeHtml('data-note="ai"')
        ->assertSee('Resumo da Bela');
});
