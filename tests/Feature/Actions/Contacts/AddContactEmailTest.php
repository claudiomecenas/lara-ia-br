<?php

use App\Actions\Contacts\AddContactEmail;
use App\Actions\Contacts\ContactActionNotAllowed;
use App\Enums\ContactEmailAlert;
use App\Enums\ContactEmailSource;
use App\Events\ConversationChanged;
use App\Models\Contact;
use App\Models\ContactEmail;
use App\Models\Conversation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Tests\Support\DenyContactUpdatePolicy;

it('adds a manual email, normalized, and adopts it as primary when the contact has none', function () {
    $actor = loginAsAttendant();
    $contact = Contact::factory()->create(['email' => null]);

    $row = app(AddContactEmail::class)->handle($contact, $actor, '  Ana@Exemplo.COM ');

    expect($row->email)->toBe('ana@exemplo.com')
        ->and($row->source)->toBe(ContactEmailSource::Manual)
        ->and($contact->refresh()->email)->toBe('ana@exemplo.com');
});

it('keeps the current primary when the contact already has one', function () {
    $actor = loginAsAttendant();
    $contact = Contact::factory()->create(['email' => 'a@exemplo.com']);

    app(AddContactEmail::class)->handle($contact, $actor, 'b@exemplo.com');

    expect($contact->refresh()->email)->toBe('a@exemplo.com')
        ->and($contact->emails()->active()->count())->toBe(2);
});

it('refuses an invalid email', function (string $value) {
    $actor = loginAsAttendant();
    $contact = Contact::factory()->create();

    expect(fn () => app(AddContactEmail::class)->handle($contact, $actor, $value))
        ->toThrow(ContactActionNotAllowed::class, 'E-mail inválido.');
})->with(['no at' => 'ana.exemplo.com', 'empty' => '  ', 'too long' => str_repeat('a', 250).'@exemplo.com']);

it('refuses an active duplicate', function () {
    $actor = loginAsAttendant();
    $contact = Contact::factory()->create(['email' => 'a@exemplo.com']);

    expect(fn () => app(AddContactEmail::class)->handle($contact, $actor, 'A@exemplo.com'))
        ->toThrow(ContactActionNotAllowed::class, 'Este e-mail já está no cadastro.');
});

it('restores a removed email as manual', function () {
    $actor = loginAsAttendant();
    $contact = Contact::factory()->create(['email' => null]);
    $removed = ContactEmail::factory()->removed()->create([
        'contact_id' => $contact->id, 'email' => 'a@exemplo.com',
        'source' => ContactEmailSource::Conversation, 'removed_by_user_id' => $actor->id,
    ]);

    $row = app(AddContactEmail::class)->handle($contact, $actor, 'a@exemplo.com');

    expect($row->id)->toBe($removed->id)
        ->and($row->removed_at)->toBeNull()
        ->and($row->removed_by_user_id)->toBeNull()
        ->and($row->source)->toBe(ContactEmailSource::Manual)
        ->and($contact->refresh()->email)->toBe('a@exemplo.com');
});

it('counts typing an unreviewed suspected typo as the team confirming it', function () {
    $actor = loginAsAttendant();
    $contact = Contact::factory()->create(['email' => null]);
    $typo = ContactEmail::factory()->create([
        'contact_id' => $contact->id, 'email' => 'ana@gmial.com', 'alert' => ContactEmailAlert::SuspectedTypo,
    ]);
    expect($typo->isActive())->toBeFalse();

    app(AddContactEmail::class)->handle($contact, $actor, 'ana@gmial.com');

    $typo->refresh();
    expect($typo->reviewed_at)->not->toBeNull()
        ->and($typo->reviewed_by_user_id)->toBe($actor->id)
        ->and($typo->isActive())->toBeTrue()
        ->and($contact->refresh()->email)->toBe('ana@gmial.com');
});

it('requires the update permission', function () {
    $actor = loginAsAttendant();
    Gate::policy(Contact::class, DenyContactUpdatePolicy::class);
    $contact = Contact::factory()->create();

    expect(fn () => app(AddContactEmail::class)->handle($contact, $actor, 'a@exemplo.com'))
        ->toThrow(AuthorizationException::class);
});

it('refuses simulation and trashed contacts', function () {
    $actor = loginAsAttendant();
    $simulation = Contact::factory()->create(['is_simulation' => true]);
    $trashed = Contact::factory()->create();
    $trashed->delete();

    expect(fn () => app(AddContactEmail::class)->handle($simulation, $actor, 'a@exemplo.com'))
        ->toThrow(ContactActionNotAllowed::class)
        ->and(fn () => app(AddContactEmail::class)->handle($trashed, $actor, 'a@exemplo.com'))
        ->toThrow(ContactActionNotAllowed::class);
});

it('tells the screens about the latest conversation of the contact', function () {
    $actor = loginAsAttendant();
    $contact = Contact::factory()->create();
    Conversation::factory()->create(['contact_id' => $contact->id]);
    $latest = Conversation::factory()->create(['contact_id' => $contact->id]);
    Event::fake([ConversationChanged::class]);

    app(AddContactEmail::class)->handle($contact, $actor, 'a@exemplo.com');

    Event::assertDispatched(ConversationChanged::class, fn ($e) => $e->conversationId === $latest->id);
    Event::assertDispatchedTimes(ConversationChanged::class, 1);
});

it('tells that a trashed contact must be restored before adding an email', function () {
    $actor = loginAsAttendant();
    $trashed = Contact::factory()->create();
    $trashed->delete();

    expect(fn () => app(AddContactEmail::class)->handle($trashed, $actor, 'ana@exemplo.com'))
        ->toThrow(ContactActionNotAllowed::class, 'Contato na lixeira: restaure antes de editar.');
});
