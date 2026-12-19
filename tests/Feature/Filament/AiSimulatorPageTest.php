<?php

use App\Enums\SimulationOutcome;
use App\Filament\Pages\AiSimulator;
use App\Filament\Resources\Simulations\SimulationResource;
use App\Livewire\Simulator\SimulationThread;
use App\Livewire\Simulator\StartSimulationForm;
use App\Models\Simulation;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationGroup;
use Livewire\Livewire;

it('redirects guests to the login page', function () {
    $this->get('/admin/simulador')->assertRedirect('/admin/login');
});

it('opens the simulator for an attendant', function () {
    loginAsAttendant();

    $this->get('/admin/simulador')->assertOk()->assertSee('Simulador da IA');
});

it('keeps the fixed label whatever name the AI answers by', function () {
    config(['services.n8n.ai_name' => 'Zeta']);
    loginAsAttendant();

    expect(AiSimulator::getNavigationLabel())->toBe('Simulador da IA');
    $this->get('/admin/simulador')->assertOk()->assertSee('Simulador da IA')->assertDontSee('Simulador da Zeta');
});

it('sits, with the simulations, in the menu group named after the configured AI', function () {
    config(['services.n8n.ai_name' => 'Zeta']);
    loginAsAttendant();

    expect(AiSimulator::getNavigationGroup())->toBe('Zeta')
        ->and(SimulationResource::getNavigationGroup())->toBe('Zeta');

    $group = collect(Filament::getNavigation())->first(fn (NavigationGroup $group): bool => $group->getLabel() === 'Zeta');

    expect($group)->not->toBeNull()
        ->and(collect($group->getItems())->map->getLabel()->all())->toBe(['Simulador da IA', 'Simulações']);
});

it('shows the start form when there is no open simulation', function () {
    $me = loginAsAttendant();
    Simulation::factory()->for($me)->create(['outcome' => SimulationOutcome::Abandoned, 'finished_at' => now()]);
    Simulation::factory()->create();

    Livewire::test(AiSimulator::class)
        ->assertSet('simulationId', null)
        ->assertSeeLivewire(StartSimulationForm::class)
        ->assertDontSeeLivewire(SimulationThread::class);
});

it('reopens the open simulation of the user', function () {
    $me = loginAsAttendant();
    $open = Simulation::factory()->for($me)->create();

    Livewire::test(AiSimulator::class)
        ->assertSet('simulationId', $open->id)
        ->assertSeeLivewire(SimulationThread::class);
});

it('reads the simulation from the url', function () {
    loginAsAttendant();
    $simulation = Simulation::factory()->create(['outcome' => SimulationOutcome::Abandoned, 'finished_at' => now()]);

    Livewire::withQueryParams(['simulacao' => $simulation->id])
        ->test(AiSimulator::class)
        ->assertSet('simulationId', $simulation->id);
});

it('switches to the thread when a simulation starts and back on a new one', function () {
    loginAsAttendant();
    $simulation = Simulation::factory()->create();

    Livewire::test(AiSimulator::class)
        ->dispatch('simulation-started', simulationId: $simulation->id)
        ->assertSet('simulationId', $simulation->id)
        ->dispatch('simulation-new')
        ->assertSet('simulationId', null);
});
