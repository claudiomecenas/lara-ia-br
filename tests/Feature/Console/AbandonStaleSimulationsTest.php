<?php

use App\Enums\SimulationOutcome;
use App\Models\ClosingReason;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Simulation;
use App\Models\Stage;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-10-20 15:00:00');
    config(['services.n8n.closing_reasons' => ['price' => 'Preço', 'disrespect' => 'Desrespeito', 'no_reply' => 'Sem resposta', 'other' => 'Outro']]);
    ClosingReason::factory()->create(['name' => 'Outro']);
    $this->sdr = Stage::factory()->handledByAi()->create(['name' => 'SDR', 'position' => 0]);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function openSimulation(int $createdHoursAgo, ?int $messageHoursAgo = null, array $attributes = []): Simulation
{
    $simulation = Simulation::factory()->create([
        'conversation_id' => Conversation::factory()->simulation()->for(test()->sdr)->for(Contact::factory()->simulation()),
        'created_at' => now()->subHours($createdHoursAgo),
        ...$attributes,
    ]);

    if ($messageHoursAgo !== null) {
        Message::factory()->for($simulation->conversation)->ai()->create(['created_at' => now()->subHours($messageHoursAgo)]);
    }

    return $simulation;
}

it('abandons simulations whose last message is older than two hours and closes the conversation', function () {
    $simulation = openSimulation(5, 3);

    $this->artisan('bela:abandon-simulations')->expectsOutput('1 simulação abandonada')->assertSuccessful();

    expect($simulation->refresh()->outcome)->toBe(SimulationOutcome::Abandoned)
        ->and($simulation->conversation->isOpen())->toBeFalse();
});

it('keeps simulations with a message in the last two hours', function () {
    $simulation = openSimulation(5, 1);

    $this->artisan('bela:abandon-simulations')->expectsOutput('Nenhuma simulação abandonada')->assertSuccessful();

    expect($simulation->refresh()->isOpen())->toBeTrue()
        ->and($simulation->conversation->isOpen())->toBeTrue();
});

it('keeps simulations already finished', function () {
    $simulation = openSimulation(5, 3, ['outcome' => SimulationOutcome::Handoff, 'finished_at' => now()->subHours(3)]);

    $this->artisan('bela:abandon-simulations')->expectsOutput('Nenhuma simulação abandonada')->assertSuccessful();

    expect($simulation->refresh()->outcome)->toBe(SimulationOutcome::Handoff);
});

it('uses the creation time when there are no messages', function () {
    $fresh = openSimulation(1);
    $stale = openSimulation(3);

    $this->artisan('bela:abandon-simulations')->expectsOutput('1 simulação abandonada')->assertSuccessful();

    expect($fresh->refresh()->isOpen())->toBeTrue()
        ->and($stale->refresh()->outcome)->toBe(SimulationOutcome::Abandoned);
});

it('pluralizes the count', function () {
    openSimulation(5, 3);
    openSimulation(6, 4);

    $this->artisan('bela:abandon-simulations')->expectsOutput('2 simulações abandonadas')->assertSuccessful();
});

it('is scheduled hourly', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event) => str_contains($event->command, 'bela:abandon-simulations'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 * * * *');
});

it('fails loudly when the "Outro" reason is missing', function () {
    ClosingReason::query()->where('name', 'Outro')->firstOrFail()->forceFill(['name' => 'Outros motivos'])->save();
    $simulation = openSimulation(5, 3);

    $this->artisan('bela:abandon-simulations')
        ->expectsOutputToContain('Motivo "Outro" indisponível; nenhuma simulação foi abandonada')
        ->assertExitCode(1);

    expect($simulation->refresh()->isOpen())->toBeTrue()
        ->and($simulation->conversation->isOpen())->toBeTrue();
});

it('fails loudly when the "Outro" reason is inactive', function () {
    ClosingReason::query()->where('name', 'Outro')->firstOrFail()->forceFill(['is_active' => false])->save();
    $simulation = openSimulation(5, 3);

    $this->artisan('bela:abandon-simulations')
        ->expectsOutputToContain('Motivo "Outro" indisponível; nenhuma simulação foi abandonada')
        ->assertExitCode(1);

    expect($simulation->refresh()->isOpen())->toBeTrue()
        ->and($simulation->conversation->isOpen())->toBeTrue();
});
