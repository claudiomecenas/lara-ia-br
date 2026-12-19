<?php

use App\Enums\ContactEmailAlert;
use App\Models\Contact;
use App\Models\ContactEmail;
use App\Models\Conversation;
use Illuminate\Database\UniqueConstraintViolationException;

it('keeps only usable emails in the active scope', function () {
    $contact = Contact::factory()->create();

    $normal = ContactEmail::factory()->for($contact)->create();
    ContactEmail::factory()->for($contact)->removed()->create();
    ContactEmail::factory()->for($contact)->create(['alert' => ContactEmailAlert::SuspectedTypo]);
    $reviewedTypo = ContactEmail::factory()->for($contact)->create([
        'alert' => ContactEmailAlert::SuspectedTypo,
        'reviewed_at' => now(),
    ]);
    $other = ContactEmail::factory()->for($contact)->create(['alert' => ContactEmailAlert::OtherContact]);

    $ids = ContactEmail::query()->active()->pluck('id')->all();

    expect($ids)->toEqualCanonicalizing([$normal->id, $reviewedTypo->id, $other->id])
        ->and($normal->isActive())->toBeTrue();
});

it('lists only unreviewed, unremoved alerts that have a conversation as pending', function () {
    $contact = Contact::factory()->create();
    $conversation = Conversation::factory()->create(['contact_id' => $contact->id]);

    $pending = ContactEmail::factory()->for($contact)->create([
        'alert' => ContactEmailAlert::OtherContact,
        'alert_conversation_id' => $conversation->id,
    ]);
    ContactEmail::factory()->for($contact)->create(['alert' => ContactEmailAlert::OtherContact]);
    ContactEmail::factory()->for($contact)->create([
        'alert' => ContactEmailAlert::OtherContact,
        'alert_conversation_id' => $conversation->id,
        'reviewed_at' => now(),
    ]);
    ContactEmail::factory()->for($contact)->removed()->create([
        'alert' => ContactEmailAlert::OtherContact,
        'alert_conversation_id' => $conversation->id,
    ]);
    ContactEmail::factory()->for($contact)->create(['alert_conversation_id' => $conversation->id]);

    expect(ContactEmail::query()->pendingAlert()->pluck('id')->all())->toBe([$pending->id]);
});

it('refuses the same email twice on one contact', function () {
    $contact = Contact::factory()->create();
    ContactEmail::factory()->for($contact)->create(['email' => 'ana@exemplo.com']);

    ContactEmail::factory()->for($contact)->create(['email' => 'ana@exemplo.com']);
})->throws(UniqueConstraintViolationException::class);

it('deletes the emails when the contact is really deleted', function () {
    $contact = Contact::factory()->create();
    ContactEmail::factory()->for($contact)->create();

    $contact->forceDelete();

    expect(ContactEmail::query()->count())->toBe(0);
});

it('knows whether the contact has an active email', function () {
    $contact = Contact::factory()->create();
    expect($contact->hasActiveEmail())->toBeFalse();

    ContactEmail::factory()->for($contact)->removed()->create();
    expect($contact->hasActiveEmail())->toBeFalse();

    ContactEmail::factory()->for($contact)->create();
    expect($contact->hasActiveEmail())->toBeTrue()
        ->and($contact->emails()->count())->toBe(2)
        ->and($contact->activeEmails()->count())->toBe(1);
});

it('recalculates the uf from the phone unless it was set by hand', function () {
    $auto = Contact::factory()->create(['phone' => '+5511998765432', 'uf_is_manual' => false]);
    $auto->phone = '+5521998765432';
    $auto->save();

    $manual = Contact::factory()->create(['phone' => '+5511998765431', 'uf_is_manual' => true]);
    $manual->uf = 'MG';
    $manual->save();
    $manual->phone = '+5521998765431';
    $manual->save();

    expect($auto->refresh()->uf)->toBe('RJ')
        ->and($manual->refresh()->uf)->toBe('MG');
});

it('has sensible defaults for the profile columns', function () {
    $contact = Contact::factory()->create()->refresh();

    expect($contact->marketing_consent->value)->toBe('unknown')
        ->and($contact->uf_is_manual)->toBeFalse()
        ->and($contact->person_type)->toBeNull()
        ->and($contact->birthday)->toBeNull();
});
