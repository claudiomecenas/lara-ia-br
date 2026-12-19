<?php

use App\Actions\Atendimento\HandOffFromAi;
use App\Actions\Atendimento\TakeOverFromAi;
use App\Actions\Atendimento\TransferConversation;
use App\Actions\Contacts\HarvestEmailsFromConversation;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Contact;
use App\Models\ContactEmail;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Models\User;

beforeEach(function () {
    $this->sdr = Stage::factory()->handledByAi()->create(['name' => 'SDR', 'position' => 0]);
    $this->atendimento = Stage::factory()->create(['name' => 'ATENDIMENTO', 'position' => 1, 'receives_ai_handoff' => true]);
    $this->logistica = Stage::factory()->create(['name' => 'LOGISTICA', 'position' => 2]);
    $this->user = User::factory()->create();
    $this->contact = Contact::factory()->create(['email' => null]);
    $this->withEmail = function (Stage $stage) {
        $conversation = Conversation::factory()->for($stage)->create(['contact_id' => $this->contact->id]);
        Message::factory()->create(['conversation_id' => $conversation->id, 'body' => 'meu e-mail é ana@exemplo.com']);

        return $conversation;
    };
});

it('harvests the email after a transfer', function () {
    $conversation = ($this->withEmail)($this->atendimento);

    app(TransferConversation::class)->handle($conversation, $this->user, stage: $this->logistica);

    expect(ContactEmail::where('contact_id', $this->contact->id)->pluck('email')->all())->toBe(['ana@exemplo.com']);
});

it('harvests the email after the Bela hands the conversation off', function () {
    $conversation = ($this->withEmail)($this->sdr);

    app(HandOffFromAi::class)->handle($conversation, 'Resumo', 'Bela');

    expect(ContactEmail::where('contact_id', $this->contact->id)->count())->toBe(1);
});

it('harvests the email after a person takes over from the Bela', function () {
    $conversation = ($this->withEmail)($this->sdr);

    app(TakeOverFromAi::class)->handle($conversation, $this->user);

    expect(ContactEmail::where('contact_id', $this->contact->id)->count())->toBe(1);
});

it('does not harvest when the transfer is refused', function () {
    $conversation = ($this->withEmail)($this->atendimento);

    expect(fn () => app(TransferConversation::class)->handle($conversation, $this->user, stage: $this->sdr))
        ->toThrow(ConversationActionNotAllowed::class);

    expect(ContactEmail::count())->toBe(0);
});

it('never lets a failing harvest break the transfer', function () {
    $conversation = ($this->withEmail)($this->atendimento);
    app()->bind(HarvestEmailsFromConversation::class, fn () => throw new RuntimeException('boom'));

    app(TransferConversation::class)->handle($conversation, $this->user, stage: $this->logistica);

    expect($conversation->refresh()->stage_id)->toBe($this->logistica->id)
        ->and(ContactEmail::count())->toBe(0);
});

it('does not harvest just by receiving a message', function () {
    $conversation = Conversation::factory()->for($this->atendimento)->create(['contact_id' => $this->contact->id]);

    Message::factory()->create(['conversation_id' => $conversation->id, 'body' => 'ana@exemplo.com']);

    expect(ContactEmail::count())->toBe(0);
});
