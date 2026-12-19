<?php

use App\Actions\Contacts\HarvestEmailsFromConversation;
use App\Enums\ContactEmailAlert;
use App\Enums\ContactEmailSource;
use App\Enums\MessageKind;
use App\Enums\MessageType;
use App\Models\Contact;
use App\Models\ContactEmail;
use App\Models\Conversation;
use App\Models\Message;

function harvestSetup(?string $text = null, array $contact = []): array
{
    $contact = Contact::factory()->create(['email' => null] + $contact);
    $conversation = Conversation::factory()->create(['contact_id' => $contact->id]);
    $message = $text === null ? null : Message::factory()->create(['conversation_id' => $conversation->id, 'body' => $text]);

    return [$contact, $conversation, $message];
}

function harvest(Conversation $conversation, bool $alerts = true)
{
    return app(HarvestEmailsFromConversation::class)->handle($conversation, $alerts);
}

it('adds an email from an inbound message and makes it primary', function () {
    [$contact, $conversation, $message] = harvestSetup('meu e-mail é ana@exemplo.com');

    $result = harvest($conversation);

    $row = ContactEmail::where('contact_id', $contact->id)->sole();
    expect($row->email)->toBe('ana@exemplo.com')
        ->and($row->source)->toBe(ContactEmailSource::Conversation)
        ->and($row->message_id)->toBe($message->id)
        ->and($row->isActive())->toBeTrue()
        ->and($contact->refresh()->email)->toBe('ana@exemplo.com')
        ->and($result->added)->toBe(1)
        ->and($result->firstEmail)->toBe(1);
});

it('ignores emails in messages that are not from the client', function (MessageType $type) {
    [$contact, $conversation] = harvestSetup();
    Message::factory()->create(['conversation_id' => $conversation->id, 'type' => $type, 'body' => 'meu e-mail é ana@exemplo.com']);

    $result = harvest($conversation);

    expect(ContactEmail::count())->toBe(0)->and($result->added)->toBe(0);
})->with([MessageType::Outbound, MessageType::Ai, MessageType::Note, MessageType::Event]);

it('does not take the emails of a shared address book contact as the client', function () {
    [$contact, $conversation] = harvestSetup();
    Message::factory()->create([
        'conversation_id' => $conversation->id,
        'kind' => MessageKind::Contacts,
        'body' => 'Contato: Fulano de Tal, +55 (11) 98888-0000',
        'meta' => ['contacts' => [['name' => 'Fulano de Tal', 'organization' => null, 'phones' => [], 'emails' => ['fulano@exemplo.com.br']]]],
    ]);

    $result = harvest($conversation);

    expect(ContactEmail::count())->toBe(0)->and($result->added)->toBe(0);
});

it('ignores an email that sits in the name or phone text of a shared contact, but still reads plain text', function () {
    [$contact, $conversation] = harvestSetup();
    Message::factory()->create([
        'conversation_id' => $conversation->id,
        'kind' => MessageKind::Contacts,
        'body' => 'Contato: fulano@exemplo.com.br, outro@exemplo.com.br',
        'meta' => ['contacts' => []],
    ]);

    $result = harvest($conversation);

    expect(ContactEmail::count())->toBe(0)->and($result->added)->toBe(0)
        ->and(Message::where('conversation_id', $conversation->id)->where('meta->note', 'email_alert')->count())->toBe(0);

    Message::factory()->create(['conversation_id' => $conversation->id, 'body' => 'meu e-mail é ana@exemplo.com']);

    expect(harvest($conversation)->added)->toBe(1)
        ->and(ContactEmail::sole()->email)->toBe('ana@exemplo.com');
});

it('does not bring back a removed email', function () {
    [$contact, $conversation] = harvestSetup('ana@exemplo.com');
    ContactEmail::factory()->removed()->create(['contact_id' => $contact->id, 'email' => 'ana@exemplo.com']);

    $result = harvest($conversation);

    expect(ContactEmail::count())->toBe(1)
        ->and(ContactEmail::sole()->removed_at)->not->toBeNull()
        ->and($result->added)->toBe(0);
});

it('records a suspected typo as pending and writes one red note', function () {
    [$contact, $conversation] = harvestSetup('ana@gmial.com');

    $result = harvest($conversation);

    $row = ContactEmail::sole();
    expect($row->alert)->toBe(ContactEmailAlert::SuspectedTypo)
        ->and($row->isActive())->toBeFalse()
        ->and($row->alert_conversation_id)->toBe($conversation->id)
        ->and($contact->refresh()->email)->toBeNull()
        ->and($result->suspectedTypos)->toBe(1);

    $note = Message::where('type', MessageType::Note->value)->sole();
    expect($note->meta)->toBe(['note' => 'email_alert'])
        ->and($note->user_id)->toBeNull()
        ->and($note->sender_name)->toBe('Lara Atende')
        ->and($note->body)->toContain('ana@gmial.com')->toContain('ana@gmail.com')
        ->and($note->body)->toStartWith('⚠ E-mail a conferir:')
        ->and($note->noteLook())->toBe('email_alert')
        ->and($note->isAiGuidance())->toBeFalse()
        ->and($note->delivery_status)->toBeNull()
        ->and($note->whatsapp_number_id)->toBeNull();
});

it('flags an email active on another real contact and keeps it active', function () {
    [$contact, $conversation] = harvestSetup('joao@exemplo.com');
    $other = Contact::factory()->create(['name' => 'Bruno Teste', 'email' => null]);
    ContactEmail::factory()->create(['contact_id' => $other->id, 'email' => 'joao@exemplo.com']);

    $result = harvest($conversation);

    $row = ContactEmail::where('contact_id', $contact->id)->sole();
    expect($row->alert)->toBe(ContactEmailAlert::OtherContact)
        ->and($row->isActive())->toBeTrue()
        ->and($result->otherContact)->toBe(1)
        ->and(Message::where('type', MessageType::Note->value)->sole()->body)
        ->toContain('Bruno Teste')
        ->toEndWith("já está no contato Bruno Teste.\nPergunte ao cliente se ele trocou de número ou usa os dois. Se for a mesma pessoa, avise a gerência para unir os contatos.");
});

it('does not alert for an address of a simulation or trashed contact', function () {
    [$contact, $conversation] = harvestSetup('joao@exemplo.com');
    $sim = Contact::factory()->create(['is_simulation' => true, 'email' => null]);
    ContactEmail::factory()->create(['contact_id' => $sim->id, 'email' => 'joao@exemplo.com']);

    $gone = Contact::factory()->create(['email' => null]);
    ContactEmail::factory()->create(['contact_id' => $gone->id, 'email' => 'joao@exemplo.com']);
    $gone->delete();

    harvest($conversation);

    expect(ContactEmail::where('contact_id', $contact->id)->sole()->alert)->toBeNull()
        ->and(Message::where('type', MessageType::Note->value)->count())->toBe(0);
});

it('writes one note for several alerts and nothing on a second run', function () {
    [$contact, $conversation] = harvestSetup('ana@gmial.com e joao@exemplo.com');
    $other = Contact::factory()->create(['name' => 'Bruno Teste', 'email' => null]);
    ContactEmail::factory()->create(['contact_id' => $other->id, 'email' => 'joao@exemplo.com']);

    harvest($conversation);
    $second = harvest($conversation);

    expect(Message::where('type', MessageType::Note->value)->count())->toBe(1)
        ->and(ContactEmail::where('contact_id', $contact->id)->count())->toBe(2)
        ->and($second->added)->toBe(0);
});

it('records alerts without conversation or note when alerts are off', function () {
    [$contact, $conversation] = harvestSetup('ana@gmial.com');

    harvest($conversation, false);

    expect(ContactEmail::sole()->alert_conversation_id)->toBeNull()
        ->and(Message::where('type', MessageType::Note->value)->count())->toBe(0);
});

it('leaves the conversation activity untouched', function () {
    [$contact, $conversation] = harvestSetup('ana@gmial.com');
    $conversation->forceFill(['last_message_preview' => 'x', 'last_message_at' => now()->subDay(), 'awaiting_reply_since' => null])->saveQuietly();
    $before = $conversation->fresh();

    harvest($conversation);

    $after = $conversation->fresh();
    expect($after->last_message_preview)->toBe('x')
        ->and($after->last_message_at?->equalTo($before->last_message_at))->toBeTrue()
        ->and($after->awaiting_reply_since)->toBeNull();
});

it('does nothing for a simulation contact or a trashed one', function () {
    [$sim, $simConversation] = harvestSetup('ana@exemplo.com', ['is_simulation' => true]);
    [$trashed, $trashedConversation] = harvestSetup('bia@exemplo.com');
    $trashed->delete();

    harvest($simConversation);
    harvest($trashedConversation);

    expect(ContactEmail::count())->toBe(0);
});

it('works with a legacy conversation', function () {
    [$contact, $conversation] = harvestSetup('ana@exemplo.com');
    $conversation->forceFill(['is_legacy' => true])->saveQuietly();

    $result = harvest(Conversation::withLegacy()->findOrFail($conversation->id));

    expect($result->added)->toBe(1);
});

it('closes the note once with the advice when two addresses belong to other contacts', function () {
    [$contact, $conversation] = harvestSetup('joao@exemplo.com e maria@exemplo.com');
    $other = Contact::factory()->create(['name' => 'Bruno Teste', 'email' => null]);
    ContactEmail::factory()->create(['contact_id' => $other->id, 'email' => 'joao@exemplo.com']);
    ContactEmail::factory()->create(['contact_id' => $other->id, 'email' => 'maria@exemplo.com']);

    harvest($conversation);

    $body = Message::where('type', MessageType::Note->value)->sole()->body;
    expect(substr_count($body, HarvestEmailsFromConversation::OTHER_CONTACT_ADVICE))->toBe(1)
        ->and($body)->toEndWith("\n".HarvestEmailsFromConversation::OTHER_CONTACT_ADVICE);
});

it('closes the note once with the advice when a typo line comes with an other-contact line', function () {
    [$contact, $conversation] = harvestSetup('ana@gmial.com e joao@exemplo.com');
    $other = Contact::factory()->create(['name' => 'Bruno Teste', 'email' => null]);
    ContactEmail::factory()->create(['contact_id' => $other->id, 'email' => 'joao@exemplo.com']);

    harvest($conversation);

    $body = Message::where('type', MessageType::Note->value)->sole()->body;
    expect(substr_count($body, HarvestEmailsFromConversation::OTHER_CONTACT_ADVICE))->toBe(1)
        ->and($body)->toEndWith("\n".HarvestEmailsFromConversation::OTHER_CONTACT_ADVICE);
});

it('leaves a typo-only note without the advice', function () {
    [$contact, $conversation] = harvestSetup('ana@gmial.com');

    harvest($conversation);

    expect(Message::where('type', MessageType::Note->value)->sole()->body)
        ->not->toContain(HarvestEmailsFromConversation::OTHER_CONTACT_ADVICE);
});
