<?php

use App\Enums\SimulationOutcome;
use App\Filament\Pages\BelaSimulator;
use App\Livewire\Simulator\SimulationThread;
use App\Livewire\Simulator\StartSimulationForm;
use App\Models\Simulation;
use Livewire\Livewire;

it('redirects guests to the login page', function () {
    $this->get('/admin/simulador')->assertRedirect('/admin/login');
});

it('opens the simulator for an attendant', function () {
    loginAsAttendant();

    $this->get('/admin/simulador')->assertOk()->assertSee('Simulador da Bela');
});

it('sits in the Bela navigation group', function () {
    expect(BelaSimulator::getNavigationGroup())->toBe('Bela');
});

it('shows the start form when there is no open simulation', function () {
    $me = loginAsAttendant();
    Simulation::factory()->for($me)->create(['outcome' => SimulationOutcome::Abandoned, 'finished_at' => now()]);
    Simulation::factory()->create();

    Livewire::test(BelaSimulator::class)
        ->assertSet('simulationId', null)
        ->assertSeeLivewire(StartSimulationForm::class)
        ->assertDontSeeLivewire(SimulationThread::class);
});

it('reopens the open simulation of the user', function () {
    $me = loginAsAttendant();
    $open = Simulation::factory()->for($me)->create();

    Livewire::test(BelaSimulator::class)
        ->assertSet('simulationId', $open->id)
        ->assertSeeLivewire(SimulationThread::class);
});

it('reads the simulation from the url', function () {
    loginAsAttendant();
    $simulation = Simulation::factory()->create(['outcome' => SimulationOutcome::Abandoned, 'finished_at' => now()]);

    Livewire::withQueryParams(['simulacao' => $simulation->id])
        ->test(BelaSimulator::class)
        ->assertSet('simulationId', $simulation->id);
});

it('switches to the thread when a simulation starts and back on a new one', function () {
    loginAsAttendant();
    $simulation = Simulation::factory()->create();

    Livewire::test(BelaSimulator::class)
        ->dispatch('simulation-started', simulationId: $simulation->id)
        ->assertSet('simulationId', $simulation->id)
        ->dispatch('simulation-new')
        ->assertSet('simulationId', null);
});
