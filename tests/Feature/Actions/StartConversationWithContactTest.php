<?php

use App\Actions\Atendimento\StartConversationWithContact;
use App\Enums\MessageType;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Stage;
use App\Models\User;

beforeEach(function () {
    $this->sdr = Stage::factory()->handledByAi()->create(['name' => 'SDR', 'position' => 0]);
    $this->atendimento = Stage::factory()->create(['name' => 'ATENDIMENTO', 'position' => 1]);
    $this->user = User::factory()->create(['name' => 'Ingrid']);
    $this->contact = Contact::factory()->create(['name' => 'Marina Exemplo']);
});

it('opens a conversation in the first human stage, already with who started it', function () {
    $conversation = app(StartConversationWithContact::class)->handle($this->contact, $this->user);

    expect($conversation->contact_id)->toBe($this->contact->id)
        ->and($conversation->stage_id)->toBe($this->atendimento->id)
        ->and($conversation->assigned_user_id)->toBe($this->user->id)
        ->and($conversation->isOpen())->toBeTrue()
        ->and($conversation->whatsappWindowOpen())->toBeFalse()
        ->and($conversation->messages()->where('type', MessageType::Event)->orderBy('id')->pluck('body')->all())
        ->toBe(['Conversa aberta', 'Ingrid iniciou a conversa']);
});

it('returns the open conversation of the contact instead of opening another', function () {
    $other = User::factory()->create();
    $open = Conversation::factory()->for($this->contact)->for($this->sdr)->create();
    $taken = Conversation::factory()->for(Contact::factory())->for($this->atendimento)->assignedTo($other)->create();

    $same = app(StartConversationWithContact::class)->handle($this->contact, $this->user);
    $stillTheirs = app(StartConversationWithContact::class)->handle($taken->contact, $this->user);

    expect($same->id)->toBe($open->id)
        ->and($same->assigned_user_id)->toBeNull()
        ->and($same->stage_id)->toBe($this->sdr->id)
        ->and($stillTheirs->id)->toBe($taken->id)
        ->and($stillTheirs->assigned_user_id)->toBe($other->id)
        ->and(Conversation::query()->count())->toBe(2);
});

it('opens a new conversation for a contact that only has closed or legacy ones', function () {
    Conversation::factory()->closed()->for($this->contact)->create();
    Conversation::factory()->legacy()->for($this->contact)->create();

    $conversation = app(StartConversationWithContact::class)->handle($this->contact, $this->user);

    expect($conversation->isOpen())->toBeTrue()
        ->and($conversation->is_legacy)->toBeFalse()
        ->and(Conversation::query()->open()->where('contact_id', $this->contact->id)->count())->toBe(1);
});

it('refuses a contact in the trash and a contact of the simulator', function () {
    $trashed = Contact::factory()->create();
    $trashed->delete();
    $simulated = Contact::factory()->simulation()->create();

    expect(fn () => app(StartConversationWithContact::class)->handle($trashed, $this->user))
        ->toThrow(ConversationActionNotAllowed::class, 'Restaure o contato antes de abrir uma conversa')
        ->and(fn () => app(StartConversationWithContact::class)->handle($simulated, $this->user))
        ->toThrow(ConversationActionNotAllowed::class, 'Contatos do simulador não recebem conversas');

    expect(Conversation::withSimulations()->count())->toBe(0);
});

it('refuses while there is no active human stage', function () {
    $this->atendimento->update(['is_active' => false]);

    expect(fn () => app(StartConversationWithContact::class)->handle($this->contact, $this->user))
        ->toThrow(ConversationActionNotAllowed::class, 'Nenhuma etapa de atendimento ativa para abrir a conversa');
});
