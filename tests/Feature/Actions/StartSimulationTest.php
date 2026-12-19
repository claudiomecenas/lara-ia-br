<?php

use App\Actions\Atendimento\StartSimulation;
use App\Enums\ContactSource;
use App\Enums\SimulationMode;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Simulation;
use App\Models\Stage;
use App\Services\LaraTransfer\ClientLookup;
use App\Services\LaraTransfer\LaraTransferClient;
use Tests\Support\FakeLaraTransferClient;

beforeEach(function () {
    $this->lara = new FakeLaraTransferClient;
    app()->instance(LaraTransferClient::class, $this->lara);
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
        ->and($simulation->conversation->contact_context['kind'])->toBe('new')
        ->and($simulation->conversation->messages()->value('body'))->toBe('Conversa aberta')
        ->and($simulation->mode)->toBe(SimulationMode::New)
        ->and($simulation->phone)->toBeNull()
        ->and($simulation->user_id)->toBe($user->id)
        ->and($simulation->isOpen())->toBeTrue()
        ->and(Conversation::query()->count())->toBe(0);
});

it('starts a client simulation with the real phone context', function () {
    $user = loginAsAttendant();
    Stage::factory()->create(['handled_by_ai' => true]);
    $this->lara->withClient('+5511999990000', new ClientLookup('Mariana Exemplo', '2025-03-10', 3, []));

    $simulation = $this->action->handle($user, SimulationMode::Client, '(11) 99999-0000', 'Mariana Exemplo');

    expect($simulation->mode)->toBe(SimulationMode::Client)
        ->and($simulation->phone)->toBe('+5511999990000')
        ->and($simulation->client_name)->toBe('Mariana Exemplo')
        ->and($simulation->conversation->contact->phone)->toBe('+5511900000001')
        ->and($simulation->conversation->contact->name)->toBe('Mariana Exemplo')
        ->and($simulation->conversation->contact_context['kind'])->toBe('client')
        ->and($simulation->conversation->contact_context['client']['name'])->toBe('Mariana Exemplo')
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
        ->toThrow(ConversationActionNotAllowed::class, 'Nenhuma etapa da Bela ativa');
    expect(Simulation::query()->count())->toBe(0)
        ->and(Contact::query()->count())->toBe(0);
});
