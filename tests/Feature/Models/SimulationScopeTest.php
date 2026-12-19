<?php

use App\Actions\Atendimento\RecordAiMessage;
use App\Enums\MessageType;
use App\Enums\SimulationMode;
use App\Filament\Resources\Contacts\Pages\ListContacts;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Simulation;
use App\Models\Stage;
use Livewire\Livewire;

it('hides simulated conversations from every query and relation', function () {
    $stage = Stage::factory()->create();
    $real = Conversation::factory()->for($stage)->create();
    $simulated = Conversation::factory()->for($stage)->simulation()->create();

    expect(Conversation::query()->pluck('id')->all())->toBe([$real->id])
        ->and(Conversation::withSimulations()->orderBy('id')->pluck('id')->all())->toBe([$real->id, $simulated->id])
        ->and($stage->conversations()->pluck('id')->all())->toBe([$real->id])
        ->and(Conversation::query()->find($simulated->id))->toBeNull()
        ->and(Conversation::withSimulations()->find($simulated->id)?->id)->toBe($simulated->id);
});

it('keeps the contact reachable from a simulated conversation', function () {
    $synthetic = Contact::factory()->simulation()->create();
    $simulated = Conversation::factory()->for($synthetic)->simulation()->create();

    $reloaded = Conversation::withSimulations()->with('contact')->findOrFail($simulated->id);

    expect($reloaded->contact->id)->toBe($synthetic->id)
        ->and($reloaded->is_simulation)->toBeTrue()
        ->and(Contact::query()->pluck('id')->all())->toContain($synthetic->id)
        ->and(Contact::query()->real()->pluck('id')->all())->not->toContain($synthetic->id);
});

it('hides simulated contacts from the contacts table', function () {
    loginAsAttendant();
    $real = Contact::factory()->create();
    $synthetic = Contact::factory()->simulation()->create();

    Livewire::test(ListContacts::class)
        ->assertCanSeeTableRecords([$real])
        ->assertCanNotSeeTableRecords([$synthetic]);
});

it('locks a simulated conversation inside an action', function () {
    $stage = Stage::factory()->handledByAi()->create();
    $simulated = Conversation::factory()->for($stage)->simulation()->create();

    $message = app(RecordAiMessage::class)->handle($simulated, 'oi', 'Bela');

    expect($message->conversation_id)->toBe($simulated->id)
        ->and($message->type)->toBe(MessageType::Ai)
        ->and($message->body)->toBe('oi');
});

it('builds a simulation from the factory', function () {
    $simulation = Simulation::factory()->create();

    expect($simulation->conversation->is_simulation)->toBeTrue()
        ->and($simulation->conversation->contact->is_simulation)->toBeTrue()
        ->and($simulation->mode)->toBe(SimulationMode::New)
        ->and($simulation->outcome)->toBeNull()
        ->and($simulation->isOpen())->toBeTrue()
        ->and($simulation->isEvaluated())->toBeFalse()
        ->and(Conversation::withSimulations()->findOrFail($simulation->conversation_id)->simulation?->id)->toBe($simulation->id);
});

it('creates synthetic phones in the reserved range', function () {
    $contacts = Contact::factory()->simulation()->count(2)->create();

    expect($contacts->pluck('phone')->every(fn (string $phone): bool => preg_match('/^\+55119\d{8}$/', $phone) === 1))->toBeTrue()
        ->and($contacts->pluck('phone')->unique())->toHaveCount(2)
        ->and($contacts->every(fn (Contact $contact): bool => $contact->is_simulation))->toBeTrue();
});
