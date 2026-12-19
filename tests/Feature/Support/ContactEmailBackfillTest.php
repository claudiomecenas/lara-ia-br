<?php

use App\Models\Contact;
use App\Models\ContactEmail;
use App\Support\ContactEmailBackfill;

it('copies the existing contact emails to contact_emails', function () {
    $manual = Contact::factory()->create(['email' => 'ana@exemplo.com']);
    $fromWhatsapp = Contact::factory()->whatsapp()->create(['email' => 'bia@exemplo.com']);
    Contact::factory()->simulation()->create(['email' => 'sim@exemplo.com']);
    Contact::factory()->create(['email' => null]);

    // The Contact hook already lists new emails; this is the state before the feature existed.
    ContactEmail::query()->delete();

    $created = ContactEmailBackfill::run();

    expect($created)->toBe(2)
        ->and(ContactEmail::query()->count())->toBe(2)
        ->and(ContactEmail::query()->where('contact_id', $manual->id)->firstOrFail()->source->value)->toBe('manual')
        ->and(ContactEmail::query()->where('contact_id', $fromWhatsapp->id)->firstOrFail()->source->value)->toBe('manual');
});

it('is idempotent', function () {
    Contact::factory()->create(['email' => 'ana@exemplo.com']);
    ContactEmail::query()->delete();

    ContactEmailBackfill::run();
    ContactEmailBackfill::run();

    expect(ContactEmail::query()->count())->toBe(1);
});
