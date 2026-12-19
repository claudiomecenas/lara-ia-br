<?php

use App\Actions\Contacts\ContactActionNotAllowed;
use App\Actions\Contacts\UpdateContactProfile;
use App\Enums\ContactPersonType;
use App\Enums\MarketingConsent;
use App\Events\ConversationChanged;
use App\Models\Contact;
use App\Models\Conversation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Tests\Support\DenyContactUpdatePolicy;

function profileData(array $overrides = []): array
{
    return array_merge([
        'name' => 'Ana Souza', 'uf' => null, 'city' => null, 'person_type' => null,
        'birthday' => null, 'marketing_consent' => 'unknown',
    ], $overrides);
}

it('saves the profile fields', function () {
    $actor = loginAsAttendant();
    $contact = Contact::factory()->create(['phone' => '+5511987654321']);

    app(UpdateContactProfile::class)->handle($contact, $actor, profileData([
        'name' => '  Ana Souza ', 'uf' => 'RJ', 'city' => ' Niterói ', 'person_type' => 'person',
        'birthday' => '1990-05-17', 'marketing_consent' => 'granted',
    ]));

    $contact->refresh();
    expect($contact->name)->toBe('Ana Souza')
        ->and($contact->uf)->toBe('RJ')
        ->and($contact->uf_is_manual)->toBeTrue()
        ->and($contact->city)->toBe('Niterói')
        ->and($contact->person_type)->toBe(ContactPersonType::Person)
        ->and($contact->birthday?->toDateString())->toBe('1990-05-17')
        ->and($contact->marketing_consent)->toBe(MarketingConsent::Granted);
});

it('goes back to the area code state when the UF is empty', function () {
    $actor = loginAsAttendant();
    $contact = Contact::factory()->create(['phone' => '+5511987654321']);
    app(UpdateContactProfile::class)->handle($contact, $actor, profileData(['uf' => 'BA']));

    app(UpdateContactProfile::class)->handle($contact, $actor, profileData(['uf' => '']));

    $contact->refresh();
    expect($contact->uf)->toBe('SP')->and($contact->uf_is_manual)->toBeFalse();
});

it('stamps the consent date only when the value changes', function () {
    $actor = loginAsAttendant();
    $contact = Contact::factory()->create();

    $this->travelTo('2026-11-27 12:00:00');
    app(UpdateContactProfile::class)->handle($contact, $actor, profileData(['marketing_consent' => 'granted']));
    expect($contact->refresh()->marketing_consent_at?->toDateTimeString())->toBe('2026-11-27 12:00:00');

    $this->travelTo('2026-11-28 12:00:00');
    app(UpdateContactProfile::class)->handle($contact, $actor, profileData(['marketing_consent' => 'granted', 'city' => 'Rio']));
    expect($contact->refresh()->marketing_consent_at?->toDateTimeString())->toBe('2026-11-27 12:00:00');

    app(UpdateContactProfile::class)->handle($contact, $actor, profileData(['marketing_consent' => 'refused']));
    expect($contact->refresh()->marketing_consent_at?->toDateTimeString())->toBe('2026-11-28 12:00:00');
});

it('refuses invalid values', function (array $overrides, string $message) {
    $actor = loginAsAttendant();
    $contact = Contact::factory()->create();

    expect(fn () => app(UpdateContactProfile::class)->handle($contact, $actor, profileData($overrides)))
        ->toThrow(ContactActionNotAllowed::class, $message);
})->with([
    'empty name' => [['name' => '  '], 'Informe o nome'],
    'unknown UF' => [['uf' => 'XX'], 'UF inválida'],
    'bad person type' => [['person_type' => 'robot'], 'Tipo de pessoa'],
    'bad consent' => [['marketing_consent' => 'maybe'], 'marketing'],
    'bad birthday' => [['birthday' => '31/02/1990'], 'Data de nascimento'],
    'future birthday' => [['birthday' => '2999-01-01'], 'Data de nascimento'],
    'name too long' => [['name' => str_repeat('a', 151)], 'O nome vai até 150 caracteres.'],
    'city too long' => [['city' => str_repeat('a', 121)], 'A cidade vai até 120 caracteres.'],
]);

it('takes a name of 150 and a city of 120 characters', function () {
    $actor = loginAsAttendant();
    $contact = Contact::factory()->create();

    app(UpdateContactProfile::class)->handle($contact, $actor, profileData(['name' => str_repeat('ã', 150), 'city' => str_repeat('é', 120)]));

    expect(mb_strlen($contact->refresh()->name))->toBe(150)->and(mb_strlen((string) $contact->city))->toBe(120);
});

it('tells that a trashed contact must be restored first', function () {
    $actor = loginAsAttendant();
    $trashed = Contact::factory()->create();
    $trashed->delete();

    expect(fn () => app(UpdateContactProfile::class)->handle($trashed, $actor, profileData()))
        ->toThrow(ContactActionNotAllowed::class, 'Contato na lixeira: restaure antes de editar.');
});

it('refuses simulation and trashed contacts', function () {
    $actor = loginAsAttendant();
    $simulation = Contact::factory()->create(['is_simulation' => true]);
    $trashed = Contact::factory()->create();
    $trashed->delete();

    expect(fn () => app(UpdateContactProfile::class)->handle($simulation, $actor, profileData()))
        ->toThrow(ContactActionNotAllowed::class)
        ->and(fn () => app(UpdateContactProfile::class)->handle($trashed, $actor, profileData()))
        ->toThrow(ContactActionNotAllowed::class);
});

it('requires the update permission', function () {
    $actor = loginAsAttendant();
    Gate::policy(Contact::class, DenyContactUpdatePolicy::class);
    $contact = Contact::factory()->create();

    expect(fn () => app(UpdateContactProfile::class)->handle($contact, $actor, profileData()))
        ->toThrow(AuthorizationException::class);
});

it('tells the screens about the latest conversation of the contact', function () {
    Event::fake([ConversationChanged::class]);
    $actor = loginAsAttendant();
    $contact = Contact::factory()->create();
    Conversation::factory()->create(['contact_id' => $contact->id]);
    $latest = Conversation::factory()->create(['contact_id' => $contact->id]);
    Event::fake([ConversationChanged::class]);

    app(UpdateContactProfile::class)->handle($contact, $actor, profileData(['city' => 'Rio']));

    Event::assertDispatched(ConversationChanged::class, fn ($e) => $e->conversationId === $latest->id);
    Event::assertDispatchedTimes(ConversationChanged::class, 1);
});
