<?php

use App\Actions\Atendimento\StartSimulation;
use App\Enums\ContactSource;
use App\Enums\SimulationMode;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Simulation;
use App\Models\Stage;
use App\Models\Tenant;

beforeEach(function () {
    $this->action = app(StartSimulation::class);
});

it('starts a new-lead simulation with a synthetic contact in the ai stage', function () {
    $user = loginAsAttendant();
    $ai = Stage::factory()->create(['handled_by_ai' => true]);

    $simulation = $this->action->handle($user, SimulationMode::New);

    expect($simulation->conversation->is_simulation)->toBeTrue()
        ->and($simulation->conversation->stage_id)->toBe($ai->id)
        ->and($simulation->conversation->contact->phone)->toBe('+5511900000001')
        ->and($simulation->conversation->contact->name)->toBe('Simulação')
        ->and($simulation->conversation->contact->is_simulation)->toBeTrue()
        ->and($simulation->conversation->contact->source)->toBe(ContactSource::Simulation)
        ->and($simulation->conversation->messages()->value('body'))->toBe('Conversa aberta')
        ->and($simulation->mode)->toBe(SimulationMode::New)
        ->and($simulation->phone)->toBeNull()
        ->and($simulation->user_id)->toBe($user->id)
        ->and($simulation->isOpen())->toBeTrue()
        ->and(Conversation::query()->count())->toBe(0);
});

it('starts a client simulation keeping the real phone only on the simulation', function () {
    $user = loginAsAttendant();
    Stage::factory()->create(['handled_by_ai' => true]);

    $simulation = $this->action->handle($user, SimulationMode::Client, '(11) 99999-0000', 'Mariana Exemplo');

    expect($simulation->mode)->toBe(SimulationMode::Client)
        ->and($simulation->phone)->toBe('+5511999990000')
        ->and($simulation->client_name)->toBe('Mariana Exemplo')
        ->and($simulation->conversation->contact->phone)->toBe('+5511900000001')
        ->and($simulation->conversation->contact->name)->toBe('Mariana Exemplo')
        ->and(Contact::query()->where('phone', '+5511999990000')->exists())->toBeFalse();
});

it('allocates distinct synthetic phones', function () {
    $user = loginAsAttendant();
    Stage::factory()->create(['handled_by_ai' => true]);

    $first = $this->action->handle($user, SimulationMode::New);
    $second = $this->action->handle($user, SimulationMode::New);

    expect($first->conversation->contact->phone)->toBe('+5511900000001')
        ->and($second->conversation->contact->phone)->toBe('+5511900000002')
        ->and($first->conversation->contact_id)->not->toBe($second->conversation->contact_id);
});

it('refuses a client simulation without a valid phone', function (?string $phone) {
    $user = loginAsAttendant();
    Stage::factory()->create(['handled_by_ai' => true]);

    expect(fn () => $this->action->handle($user, SimulationMode::Client, $phone))
        ->toThrow(ConversationActionNotAllowed::class, 'Informe o telefone do cliente');
    expect(Simulation::query()->count())->toBe(0)
        ->and(Contact::query()->count())->toBe(0);
})->with([null, '', 'abc']);

it('refuses without an active ai stage', function () {
    $user = loginAsAttendant();
    Stage::factory()->create(['handled_by_ai' => true, 'is_active' => false]);
    Stage::factory()->create();

    expect(fn () => $this->action->handle($user, SimulationMode::New))
        ->toThrow(ConversationActionNotAllowed::class, 'Nenhuma etapa da IA ativa');
    expect(Simulation::query()->count())->toBe(0)
        ->and(Contact::query()->count())->toBe(0);
});

it('refuses at the monthly cap, saying which cap, with the AI on or off', function (bool $aiOn) {
    $aiOn ? turnAiOn() : turnAiOff();
    $company = Tenant::query()->findOrFail('principal');
    setAiCap($company, 10);
    setAiUsage($company, 10);
    Stage::factory()->create(['handled_by_ai' => true]);

    expect(fn () => $this->action->handle(loginAsAttendant(), SimulationMode::New))
        ->toThrow(ConversationActionNotAllowed::class, 'A IA atingiu o teto mensal de 10 mensagens');
    expect(Simulation::query()->count())->toBe(0)
        ->and(Contact::query()->count())->toBe(0);
})->with(['AI on' => true, 'AI off' => false]);

it('starts with the AI off while the cap is not reached', function () {
    turnAiOff();
    $company = Tenant::query()->findOrFail('principal');
    setAiCap($company, 10);
    setAiUsage($company, 9);
    Stage::factory()->create(['handled_by_ai' => true]);

    expect($this->action->handle(loginAsAttendant(), SimulationMode::New)->isOpen())->toBeTrue();
});
