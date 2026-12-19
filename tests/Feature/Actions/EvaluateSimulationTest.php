<?php

use App\Actions\Atendimento\EvaluateSimulation;
use App\Enums\SimulationOutcome;
use App\Enums\SimulationVerdict;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Simulation;
use App\Models\User;

beforeEach(function () {
    $this->tester = User::factory()->create();
    $this->finished = fn () => Simulation::factory()->create([
        'user_id' => $this->tester->id,
        'outcome' => SimulationOutcome::Handoff,
        'finished_at' => now(),
    ]);
    $this->action = app(EvaluateSimulation::class);
});

it('evaluates once by the tester', function () {
    $simulation = ($this->finished)();

    $result = $this->action->handle($simulation, $this->tester, SimulationVerdict::Wrong, '  Perguntou a data duas vezes  ');

    expect($result->verdict)->toBe(SimulationVerdict::Wrong)
        ->and($result->comment)->toBe('Perguntou a data duas vezes')
        ->and($simulation->refresh()->isEvaluated())->toBeTrue();
});

it('stores an empty comment as null', function () {
    $simulation = ($this->finished)();

    $this->action->handle($simulation, $this->tester, SimulationVerdict::Ok, '   ');

    expect($simulation->refresh()->verdict)->toBe(SimulationVerdict::Ok)
        ->and($simulation->comment)->toBeNull();
});

it('refuses evaluation while open, twice, or by someone else', function () {
    $open = Simulation::factory()->create(['user_id' => $this->tester->id]);
    $evaluated = ($this->finished)();
    $evaluated->forceFill(['verdict' => SimulationVerdict::Ok])->save();
    $other = ($this->finished)();

    expect(fn () => $this->action->handle($open, $this->tester, SimulationVerdict::Ok, null))
        ->toThrow(ConversationActionNotAllowed::class, 'Encerre a simulação antes de avaliar')
        ->and(fn () => $this->action->handle($evaluated, $this->tester, SimulationVerdict::Wrong, null))
        ->toThrow(ConversationActionNotAllowed::class, 'A simulação já foi avaliada')
        ->and(fn () => $this->action->handle($other, User::factory()->create(), SimulationVerdict::Ok, null))
        ->toThrow(ConversationActionNotAllowed::class, 'Só quem testou pode avaliar');
    expect($open->refresh()->verdict)->toBeNull()
        ->and($other->refresh()->verdict)->toBeNull();
});

it('refuses a comment over 1000 characters', function () {
    $simulation = ($this->finished)();

    expect(fn () => $this->action->handle($simulation, $this->tester, SimulationVerdict::Ok, str_repeat('a', 1001)))
        ->toThrow(ConversationActionNotAllowed::class, 'O comentário pode ter no máximo 1000 caracteres');
    expect($simulation->refresh()->verdict)->toBeNull();
});
