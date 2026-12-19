<?php

use App\Actions\Contacts\ContactActionNotAllowed;
use App\Actions\Contacts\FixContactEmailTypo;
use App\Enums\ContactEmailAlert;
use App\Enums\ContactEmailSource;
use App\Models\Contact;
use App\Models\ContactEmail;
use App\Models\Conversation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Tests\Support\DenyContactUpdatePolicy;

function typoRow(Contact $contact, string $email = 'ana@gmial.com', array $attributes = []): ContactEmail
{
    return ContactEmail::factory()->create([
        'contact_id' => $contact->id, 'email' => $email, 'source' => ContactEmailSource::Conversation,
        'alert' => ContactEmailAlert::SuspectedTypo, ...$attributes,
    ]);
}

it('removes the typo and adds the suggestion as the primary', function () {
    $actor = loginAsAttendant();
    $contact = Contact::factory()->create(['email' => null]);
    $conversation = Conversation::factory()->for($contact)->create();
    $typo = typoRow($contact, attributes: ['alert_conversation_id' => $conversation->id]);

    $fixed = app(FixContactEmailTypo::class)->handle($typo, $actor);

    expect($fixed->email)->toBe('ana@gmail.com')
        ->and($fixed->isActive())->toBeTrue()
        ->and($fixed->source)->toBe(ContactEmailSource::Manual)
        ->and($typo->fresh()->removed_at)->not->toBeNull()
        ->and($typo->fresh()->removed_by_user_id)->toBe($actor->id)
        ->and($contact->fresh()->email)->toBe('ana@gmail.com')
        ->and(ContactEmail::pendingAlert()->where('contact_id', $contact->id)->exists())->toBeFalse();
});

it('only removes the typo when the right address is already there', function () {
    $actor = loginAsAttendant();
    $contact = Contact::factory()->create(['email' => 'ana@gmail.com']);
    $typo = typoRow($contact);
    $right = ContactEmail::where('contact_id', $contact->id)->where('email', 'ana@gmail.com')->sole();

    expect(app(FixContactEmailTypo::class)->handle($typo, $actor)->id)->toBe($right->id)
        ->and($typo->fresh()->removed_at)->not->toBeNull()
        ->and(ContactEmail::active()->where('contact_id', $contact->id)->pluck('email')->all())->toBe(['ana@gmail.com']);
});

it('restores the suggestion when it had been removed', function () {
    $actor = loginAsAttendant();
    $contact = Contact::factory()->create();
    $removed = ContactEmail::factory()->for($contact)->removed()->create(['email' => 'ana@gmail.com']);

    $fixed = app(FixContactEmailTypo::class)->handle(typoRow($contact), $actor);

    expect($fixed->id)->toBe($removed->id)->and($fixed->fresh()->isActive())->toBeTrue();
});

it('refuses a row that is not a pending typo', function (array $attributes) {
    $actor = loginAsAttendant();
    $row = typoRow(Contact::factory()->create(), attributes: $attributes);

    expect(fn () => app(FixContactEmailTypo::class)->handle($row, $actor))
        ->toThrow(ContactActionNotAllowed::class, 'Este e-mail não tem aviso de erro de digitação.');
})->with([
    'no alert' => [['alert' => null]],
    'other contact alert' => [['alert' => ContactEmailAlert::OtherContact]],
    'reviewed' => [['reviewed_at' => now()]],
    'removed' => [['removed_at' => now()]],
]);

it('refuses when there is no suggestion and keeps the row', function () {
    $actor = loginAsAttendant();
    $row = typoRow(Contact::factory()->create(), 'ana@exemplo.com');

    expect(fn () => app(FixContactEmailTypo::class)->handle($row, $actor))
        ->toThrow(ContactActionNotAllowed::class, 'Não há correção sugerida para este e-mail.');
    expect($row->fresh()->removed_at)->toBeNull();
});

it('refuses simulation and trashed contacts', function () {
    $actor = loginAsAttendant();
    $simRow = typoRow(Contact::factory()->simulation()->create());
    $trashed = Contact::factory()->create();
    $trashedRow = typoRow($trashed);
    $trashed->delete();

    expect(fn () => app(FixContactEmailTypo::class)->handle($simRow, $actor))->toThrow(ContactActionNotAllowed::class)
        ->and(fn () => app(FixContactEmailTypo::class)->handle($trashedRow, $actor))->toThrow(ContactActionNotAllowed::class);
});

it('requires the update permission', function () {
    $actor = loginAsAttendant();
    Gate::policy(Contact::class, DenyContactUpdatePolicy::class);
    $row = typoRow(Contact::factory()->create());

    expect(fn () => app(FixContactEmailTypo::class)->handle($row, $actor))->toThrow(AuthorizationException::class);
    expect($row->fresh()->removed_at)->toBeNull();
});
