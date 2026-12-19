<?php

use App\Enums\ContactSource;
use App\Models\Contact;
use Illuminate\Database\UniqueConstraintViolationException;

it('exposes the uppercase initial of the name', function () {
    expect(Contact::factory()->make(['name' => 'rafaela ferreira'])->initial)->toBe('R');
});

it('falls back to a question mark when the name has no letter', function () {
    expect(Contact::factory()->make(['name' => '   '])->initial)->toBe('?');
});

it('rejects duplicated phones', function () {
    Contact::factory()->create(['phone' => '+5511999990000']);

    Contact::factory()->create(['phone' => '+5511999990000']);
})->throws(UniqueConstraintViolationException::class);

it('finds a contact by its canonical phone', function () {
    $contact = Contact::factory()->create(['phone' => '+5511987654321']);

    expect(Contact::findByPhone('+5511987654321')?->is($contact))->toBeTrue()
        ->and(Contact::findByPhone('+5511900000000'))->toBeNull();
});

it('normalizes the phone to e164 with the ninth digit when saving', function (string $raw, string $expected) {
    $contact = Contact::factory()->create(['phone' => $raw]);

    expect($contact->refresh()->phone)->toBe($expected);
})->with([
    'local with spaces and dash' => ['11 98765-4321', '+5511987654321'],
    'international without the ninth digit' => ['+551187654321', '+5511987654321'],
    'already canonical' => ['+5511987654321', '+5511987654321'],
    'foreign number' => ['+1 415 555 2671', '+14155552671'],
]);

it('refuses a phone it cannot normalize', function () {
    Contact::factory()->make(['phone' => '123']);
})->throws(InvalidArgumentException::class, 'Telefone inválido: 123');

it('ignores synthetic contacts when finding by phone', function () {
    Contact::factory()->simulation()->create(['phone' => '+5511900000001']);

    expect(Contact::findByPhone('+5511900000001'))->toBeNull();
});

it('derives the state from the area code and follows phone changes', function () {
    $contact = Contact::factory()->create(['phone' => '+5521998765432']);

    expect($contact->refresh()->uf)->toBe('RJ');

    $contact->update(['phone' => '+5531998765432']);

    expect($contact->refresh()->uf)->toBe('MG');
});

it('defaults the source to manual', function () {
    $contact = Contact::query()->create(['name' => 'Ana', 'phone' => '+5521998765432']);

    expect($contact->refresh()->source)->toBe(ContactSource::Manual);
});

it('soft deletes and hides the contact from findByPhone', function () {
    $contact = Contact::factory()->create(['phone' => '+5511987654321']);

    $contact->delete();

    expect($contact->refresh()->deleted_at)->not->toBeNull()
        ->and(Contact::findByPhone('+5511987654321'))->toBeNull()
        ->and(Contact::findByPhoneWithTrashed('+5511987654321')?->is($contact))->toBeTrue();
});

it('detects a placeholder name', function () {
    $formatted = Contact::factory()->make(['name' => '+55 (11) 98765-4321', 'phone' => '+5511987654321']);
    $raw = Contact::factory()->make(['name' => '+5511987654321', 'phone' => '+5511987654321']);
    $named = Contact::factory()->make(['name' => 'Ana', 'phone' => '+5511987654321']);

    expect($formatted->hasPlaceholderName())->toBeTrue()
        ->and($raw->hasPlaceholderName())->toBeTrue()
        ->and($named->hasPlaceholderName())->toBeFalse();
});

it('sends to the id Meta gave when the contact has one', function () {
    $contact = Contact::factory()->create(['phone' => '+5511988880000', 'wa_id' => '551188880000']);

    expect($contact->whatsappRecipient())->toBe('551188880000');
});

it('sends to the digits of the phone when Meta never gave an id', function () {
    $contact = Contact::factory()->create(['phone' => '+5567991110000', 'wa_id' => null]);

    expect($contact->whatsappRecipient())->toBe('5567991110000');
});
