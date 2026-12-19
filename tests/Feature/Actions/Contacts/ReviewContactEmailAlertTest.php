<?php

use App\Actions\Contacts\ContactActionNotAllowed;
use App\Actions\Contacts\ReviewContactEmailAlert;
use App\Enums\ContactEmailAlert;
use App\Models\Contact;
use App\Models\ContactEmail;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Tests\Support\DenyContactUpdatePolicy;

it('records who reviewed the alert and adopts the email when the contact has none', function () {
    $actor = loginAsAttendant();
    $contact = Contact::factory()->create(['email' => null]);
    $row = ContactEmail::factory()->create([
        'contact_id' => $contact->id, 'email' => 'ana@gmial.com', 'alert' => ContactEmailAlert::SuspectedTypo,
    ]);

    app(ReviewContactEmailAlert::class)->handle($row, $actor);

    $row->refresh();
    expect($row->reviewed_at)->not->toBeNull()
        ->and($row->reviewed_by_user_id)->toBe($actor->id)
        ->and($row->isActive())->toBeTrue()
        ->and($contact->refresh()->email)->toBe('ana@gmial.com');
});

it('refuses an email without a pending alert', function () {
    $actor = loginAsAttendant();
    $plain = ContactEmail::factory()->create();
    $reviewed = ContactEmail::factory()->create(['alert' => ContactEmailAlert::OtherContact, 'reviewed_at' => now()]);
    $removed = ContactEmail::factory()->removed()->create(['alert' => ContactEmailAlert::OtherContact]);

    foreach ([$plain, $reviewed, $removed] as $row) {
        expect(fn () => app(ReviewContactEmailAlert::class)->handle($row, $actor))->toThrow(ContactActionNotAllowed::class);
    }
});

it('refuses simulation and trashed contacts', function () {
    $actor = loginAsAttendant();
    $sim = Contact::factory()->create(['is_simulation' => true]);
    $simRow = ContactEmail::factory()->create(['contact_id' => $sim->id, 'alert' => ContactEmailAlert::OtherContact]);
    $trashed = Contact::factory()->create();
    $trashedRow = ContactEmail::factory()->create(['contact_id' => $trashed->id, 'alert' => ContactEmailAlert::OtherContact]);
    $trashed->delete();

    expect(fn () => app(ReviewContactEmailAlert::class)->handle($simRow, $actor))->toThrow(ContactActionNotAllowed::class)
        ->and(fn () => app(ReviewContactEmailAlert::class)->handle($trashedRow, $actor))->toThrow(ContactActionNotAllowed::class);
});

it('requires the update permission', function () {
    $actor = loginAsAttendant();
    Gate::policy(Contact::class, DenyContactUpdatePolicy::class);
    $row = ContactEmail::factory()->create(['alert' => ContactEmailAlert::OtherContact]);

    expect(fn () => app(ReviewContactEmailAlert::class)->handle($row, $actor))->toThrow(AuthorizationException::class);
});
