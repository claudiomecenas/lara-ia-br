<?php

use App\Actions\Contacts\TrashContact;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Contact;
use App\Models\Conversation;

it('sends a contact without an open conversation to the trash and keeps the history', function () {
    $contact = Contact::factory()->create();
    $closed = Conversation::factory()->for($contact)->closed()->create();

    app(TrashContact::class)->handle($contact);

    expect(Contact::query()->find($contact->id))->toBeNull()
        ->and(Contact::onlyTrashed()->find($contact->id))->not->toBeNull()
        ->and(Conversation::query()->find($closed->id))->not->toBeNull()
        ->and($closed->fresh()?->contact->id)->toBe($contact->id);
});

it('refuses a contact with an open conversation', function () {
    $contact = Contact::factory()->create();
    Conversation::factory()->for($contact)->create();

    expect(fn () => app(TrashContact::class)->handle($contact))
        ->toThrow(ConversationActionNotAllowed::class, 'Feche a conversa antes de excluir o contato');

    expect(Contact::query()->find($contact->id))->not->toBeNull();
});
