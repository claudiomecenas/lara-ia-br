<?php

use App\Actions\Contacts\ContactActionNotAllowed;
use App\Actions\Contacts\MakeContactEmailPrimary;
use App\Enums\ContactEmailAlert;
use App\Models\Contact;
use App\Models\ContactEmail;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Tests\Support\DenyContactUpdatePolicy;

it('makes an active email the primary and keeps the old one in the list', function () {
    $actor = loginAsAttendant();
    $contact = Contact::factory()->create(['email' => 'a@exemplo.com']);
    $second = ContactEmail::factory()->create(['contact_id' => $contact->id, 'email' => 'b@exemplo.com']);

    app(MakeContactEmailPrimary::class)->handle($second, $actor);

    expect($contact->refresh()->email)->toBe('b@exemplo.com')
        ->and($contact->emails()->active()->count())->toBe(2);
});

it('refuses an email that is not active', function () {
    $actor = loginAsAttendant();
    $removed = ContactEmail::factory()->removed()->create();
    $typo = ContactEmail::factory()->create(['alert' => ContactEmailAlert::SuspectedTypo]);

    expect(fn () => app(MakeContactEmailPrimary::class)->handle($removed, $actor))->toThrow(ContactActionNotAllowed::class)
        ->and(fn () => app(MakeContactEmailPrimary::class)->handle($typo, $actor))->toThrow(ContactActionNotAllowed::class);
});

it('refuses simulation and trashed contacts', function () {
    $actor = loginAsAttendant();
    $sim = Contact::factory()->create(['is_simulation' => true]);
    $simRow = ContactEmail::factory()->create(['contact_id' => $sim->id]);
    $trashed = Contact::factory()->create();
    $trashedRow = ContactEmail::factory()->create(['contact_id' => $trashed->id]);
    $trashed->delete();

    expect(fn () => app(MakeContactEmailPrimary::class)->handle($simRow, $actor))->toThrow(ContactActionNotAllowed::class)
        ->and(fn () => app(MakeContactEmailPrimary::class)->handle($trashedRow, $actor))->toThrow(ContactActionNotAllowed::class);
});

it('requires the update permission', function () {
    $actor = loginAsAttendant();
    Gate::policy(Contact::class, DenyContactUpdatePolicy::class);
    $row = ContactEmail::factory()->create();

    expect(fn () => app(MakeContactEmailPrimary::class)->handle($row, $actor))->toThrow(AuthorizationException::class);
});
