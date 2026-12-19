<?php

use App\Actions\Contacts\ContactActionNotAllowed;
use App\Actions\Contacts\RemoveContactEmail;
use App\Models\Contact;
use App\Models\ContactEmail;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Tests\Support\DenyContactUpdatePolicy;

it('marks the email as removed by the actor', function () {
    $actor = loginAsAttendant();
    $contact = Contact::factory()->create(['email' => 'a@exemplo.com']);
    $second = ContactEmail::factory()->create(['contact_id' => $contact->id, 'email' => 'b@exemplo.com']);

    app(RemoveContactEmail::class)->handle($second, $actor);

    expect($second->refresh()->removed_at)->not->toBeNull()
        ->and($second->removed_by_user_id)->toBe($actor->id)
        ->and($contact->refresh()->email)->toBe('a@exemplo.com');
});

it('promotes the oldest active email when the primary is removed', function () {
    $actor = loginAsAttendant();
    $contact = Contact::factory()->create(['email' => 'a@exemplo.com']);
    ContactEmail::factory()->create(['contact_id' => $contact->id, 'email' => 'b@exemplo.com']);
    $primary = $contact->emails()->where('email', 'a@exemplo.com')->firstOrFail();

    app(RemoveContactEmail::class)->handle($primary, $actor);

    expect($contact->refresh()->email)->toBe('b@exemplo.com');
});

it('empties the primary when the last email is removed', function () {
    $actor = loginAsAttendant();
    $contact = Contact::factory()->create(['email' => 'a@exemplo.com']);

    app(RemoveContactEmail::class)->handle($contact->emails()->firstOrFail(), $actor);

    expect($contact->refresh()->email)->toBeNull();
});

it('refuses an email already removed', function () {
    $actor = loginAsAttendant();
    $row = ContactEmail::factory()->removed()->create();

    expect(fn () => app(RemoveContactEmail::class)->handle($row, $actor))
        ->toThrow(ContactActionNotAllowed::class);
});

it('refuses simulation and trashed contacts', function () {
    $actor = loginAsAttendant();
    $sim = Contact::factory()->create(['is_simulation' => true]);
    $simRow = ContactEmail::factory()->create(['contact_id' => $sim->id]);
    $trashed = Contact::factory()->create();
    $trashedRow = ContactEmail::factory()->create(['contact_id' => $trashed->id]);
    $trashed->delete();

    expect(fn () => app(RemoveContactEmail::class)->handle($simRow, $actor))->toThrow(ContactActionNotAllowed::class)
        ->and(fn () => app(RemoveContactEmail::class)->handle($trashedRow, $actor))->toThrow(ContactActionNotAllowed::class);
});

it('requires the update permission', function () {
    $actor = loginAsAttendant();
    Gate::policy(Contact::class, DenyContactUpdatePolicy::class);
    $row = ContactEmail::factory()->create();

    expect(fn () => app(RemoveContactEmail::class)->handle($row, $actor))->toThrow(AuthorizationException::class);
});
