<?php

use App\Enums\ContactEmailAlert;
use App\Enums\ContactEmailSource;
use App\Enums\ContactSource;
use App\Models\Contact;
use App\Models\ContactEmail;
use App\Support\ContactEmails;

it('normalizes to trimmed lowercase', function () {
    expect(ContactEmails::normalize('  Ana@Exemplo.COM '))->toBe('ana@exemplo.com');
});

it('creates a manual active row when a contact is created with an email', function () {
    $contact = Contact::factory()->create(['email' => 'a@exemplo.com']);

    $rows = $contact->emails()->get();
    expect($rows)->toHaveCount(1)
        ->and($rows[0]->email)->toBe('a@exemplo.com')
        ->and($rows[0]->source)->toBe(ContactEmailSource::Manual)
        ->and($rows[0]->removed_at)->toBeNull();
});

it('creates a manual row whatever the source of the contact', function () {
    $contact = Contact::factory()->create(['email' => 'j@exemplo.com', 'source' => ContactSource::Whatsapp]);

    expect($contact->emails()->first()->source)->toBe(ContactEmailSource::Manual);
});

it('lowercases mixed case emails in the list', function () {
    $contact = Contact::factory()->create(['email' => 'Ana@Exemplo.com']);

    expect($contact->emails()->first()->email)->toBe('ana@exemplo.com');
});

it('replaces the old row when the email changes', function () {
    $contact = Contact::factory()->create(['email' => 'a@exemplo.com']);
    $contact->update(['email' => 'b@exemplo.com']);

    $a = $contact->emails()->where('email', 'a@exemplo.com')->first();
    $b = $contact->emails()->where('email', 'b@exemplo.com')->first();
    expect($a->removed_at)->not->toBeNull()
        ->and($b->removed_at)->toBeNull()
        ->and($contact->fresh()->email)->toBe('b@exemplo.com');
});

it('promotes another active row when the email is cleared', function () {
    $contact = Contact::factory()->create(['email' => 'a@exemplo.com']);
    ContactEmail::factory()->create(['contact_id' => $contact->id, 'email' => 'c@exemplo.com']);

    $contact->update(['email' => null]);

    expect($contact->fresh()->email)->toBe('c@exemplo.com')
        ->and($contact->emails()->where('email', 'a@exemplo.com')->first()->removed_at)->not->toBeNull();
});

it('leaves email null when cleared with no other row', function () {
    $contact = Contact::factory()->create(['email' => 'a@exemplo.com']);
    $contact->update(['email' => null]);

    expect($contact->fresh()->email)->toBeNull()
        ->and($contact->hasActiveEmail())->toBeFalse();
});

it('restores a removed row instead of duplicating it', function () {
    $contact = Contact::factory()->create(['email' => 'a@exemplo.com']);
    $contact->update(['email' => 'b@exemplo.com']);
    $contact->update(['email' => 'A@exemplo.com']);

    $rows = $contact->emails()->where('email', 'a@exemplo.com')->get();
    expect($rows)->toHaveCount(1)
        ->and($rows[0]->removed_at)->toBeNull()
        ->and($contact->emails()->count())->toBe(2);
});

it('never promotes an unreviewed suspected typo', function () {
    $contact = Contact::factory()->create(['email' => 'a@exemplo.com']);
    ContactEmail::factory()->create([
        'contact_id' => $contact->id, 'email' => 'typo@exemplo.com', 'alert' => ContactEmailAlert::SuspectedTypo,
    ]);

    $contact->update(['email' => null]);

    expect($contact->fresh()->email)->toBeNull();
});

it('adopt only acts when the contact has no primary email', function () {
    $contact = Contact::factory()->create(['email' => null]);
    $first = ContactEmail::factory()->create(['contact_id' => $contact->id, 'email' => 'x@exemplo.com']);
    ContactEmails::adopt($first);
    expect($contact->fresh()->email)->toBe('x@exemplo.com');

    $second = ContactEmail::factory()->create(['contact_id' => $contact->id, 'email' => 'y@exemplo.com']);
    ContactEmails::adopt($second);
    expect($contact->fresh()->email)->toBe('x@exemplo.com');
});

it('adopt ignores suspected typos and removed rows', function () {
    $contact = Contact::factory()->create(['email' => null]);
    $typo = ContactEmail::factory()->create([
        'contact_id' => $contact->id, 'alert' => ContactEmailAlert::SuspectedTypo,
    ]);
    $removed = ContactEmail::factory()->removed()->create(['contact_id' => $contact->id]);

    ContactEmails::adopt($typo);
    ContactEmails::adopt($removed);

    expect($contact->fresh()->email)->toBeNull();
});

it('counts setting contacts.email to an unreviewed suspected typo as the team confirming it', function () {
    $contact = Contact::factory()->create(['email' => null]);
    $typo = ContactEmail::factory()->create([
        'contact_id' => $contact->id, 'email' => 'ana@gmial.com', 'alert' => ContactEmailAlert::SuspectedTypo,
    ]);

    $contact->update(['email' => 'ana@gmial.com']);

    $typo->refresh();
    expect($typo->reviewed_at)->not->toBeNull()
        ->and($typo->reviewed_by_user_id)->toBeNull()
        ->and($typo->isActive())->toBeTrue();
});
