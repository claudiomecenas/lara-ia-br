<?php

use App\Enums\SimulationMode;
use App\Livewire\Simulator\StartSimulationForm;
use App\Models\Contact;
use App\Models\Simulation;
use App\Models\Stage;
use App\Services\LaraTransfer\LaraTransferClient;
use App\Services\N8n\N8nClient;
use App\Services\N8n\UnconfiguredN8nClient;
use Livewire\Livewire;
use Tests\Support\FakeLaraTransferClient;
use Tests\Support\FakeN8nClient;

beforeEach(function () {
    $this->me = loginAsAttendant();
    $this->lara = new FakeLaraTransferClient;
    app()->instance(LaraTransferClient::class, $this->lara);
    app()->instance(N8nClient::class, new FakeN8nClient);
    $this->stage = Stage::factory()->create(['handled_by_ai' => true]);
});

it('starts a new lead simulation from the form', function () {
    $component = Livewire::test(StartSimulationForm::class)->call('start');

    $simulation = Simulation::query()->sole();

    $component->assertHasNoErrors()->assertDispatched('simulation-started', simulationId: $simulation->id);
    expect($simulation->mode)->toBe(SimulationMode::New)
        ->and($simulation->user_id)->toBe($this->me->id);
});

it('requires a phone for a client simulation', function () {
    Livewire::test(StartSimulationForm::class)
        ->set('isClient', true)
        ->call('start')
        ->assertHasErrors('phone')
        ->assertNotDispatched('simulation-started');

    expect(Simulation::query()->count())->toBe(0);
});

it('refuses an invalid manual phone', function () {
    Livewire::test(StartSimulationForm::class)
        ->set('isClient', true)
        ->set('manualPhone', '123')
        ->call('start')
        ->assertHasErrors('manualPhone');

    expect(Simulation::query()->count())->toBe(0);
});

it('starts a client simulation with a typed phone', function () {
    Livewire::test(StartSimulationForm::class)
        ->set('isClient', true)
        ->set('manualPhone', '(11) 98888-7777')
        ->call('start')
        ->assertHasNoErrors()
        ->assertDispatched('simulation-started');

    $simulation = Simulation::query()->sole();
    expect($simulation->mode)->toBe(SimulationMode::Client)
        ->and($simulation->phone)->toBe('+5511988887777');
});

it('offers search results from both sources', function () {
    $this->lara->withSearchResults([['name' => 'Mariana Exemplo', 'phone' => '+5511999990000']]);
    Contact::factory()->create(['name' => 'Marcos Teste', 'phone' => '+5511977776666']);

    Livewire::test(StartSimulationForm::class)
        ->call('search', 'mar')
        ->assertReturned(fn (array $options): bool => array_keys($options) === ['+5511999990000', '+5511977776666']
            && str_contains($options['+5511999990000'], 'Mariana Exemplo')
            && str_contains($options['+5511999990000'], 'Cliente')
            && str_contains($options['+5511977776666'], 'Marcos Teste')
            && str_contains($options['+5511977776666'], 'Contato'))
        ->assertSet('lookupUnavailable', false);
});

it('starts a client simulation with the chosen contact and its name', function () {
    $this->lara->withSearchResults([['name' => 'Mariana Exemplo', 'phone' => '+5511999990000']]);

    Livewire::test(StartSimulationForm::class)
        ->set('isClient', true)
        ->call('search', 'mar')
        ->set('phone', '+5511999990000')
        ->call('start')
        ->assertHasNoErrors()
        ->assertDispatched('simulation-started');

    $simulation = Simulation::query()->sole();
    expect($simulation->phone)->toBe('+5511999990000')
        ->and($simulation->client_name)->toBe('Mariana Exemplo');
});

it('warns when the LaraTransfer search fails', function () {
    app()->instance(LaraTransferClient::class, (new FakeLaraTransferClient)->failing());

    Livewire::test(StartSimulationForm::class)
        ->set('isClient', true)
        ->call('search', 'mar')
        ->assertSet('lookupUnavailable', true)
        ->assertSee('O LaraTransfer não respondeu; só os contatos do Lara Atende aparecem');
});

it('disables the form without the n8n webhook', function () {
    app()->instance(N8nClient::class, new UnconfiguredN8nClient);

    Livewire::test(StartSimulationForm::class)
        ->assertSee('Configure N8N_SIMULATION_WEBHOOK_URL para usar o simulador')
        ->call('start')
        ->assertNotDispatched('simulation-started');

    expect(Simulation::query()->count())->toBe(0);
});

it('turns a domain refusal into a notification', function () {
    $this->stage->update(['handled_by_ai' => false]);

    Livewire::test(StartSimulationForm::class)
        ->call('start')
        ->assertNotified('Nenhuma etapa da Bela ativa')
        ->assertNotDispatched('simulation-started');
});
