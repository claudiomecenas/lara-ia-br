<?php

use App\Actions\Whatsapp\ImportMetaPhoneNumbers;
use App\Actions\Whatsapp\ListMetaPhoneNumbers;
use App\Actions\Whatsapp\RegisterWhatsappNumber;
use App\Actions\Whatsapp\WhatsappActionNotAllowed;
use App\Enums\WhatsappAccountFailure;
use App\Models\WhatsappNumber;
use App\Services\Whatsapp\MetaPhoneNumber;
use App\Services\Whatsapp\WhatsappAccountApi;
use App\Support\TenantSettings;
use App\Support\WhatsappNumberRegistry;
use Tests\Support\FakeWhatsappAccountApi;

/**
 * Three invented numbers of the account at Meta, in the way Meta shows the phone.
 *
 * @return list<MetaPhoneNumber>
 */
function threeMetaNumbers(): array
{
    return [
        new MetaPhoneNumber('100000000000001', '+55 11 99999-0001'),
        new MetaPhoneNumber('100000000000002', '+55 11 99999-0002'),
        new MetaPhoneNumber('100000000000003', '+55 21 3333-0003'),
    ];
}

it('lists every number of the account with its id, its phone and the mark', function () {
    storeWhatsappCredentials();
    $fake = useFakeAccountApi(FakeWhatsappAccountApi::returning(threeMetaNumbers()));

    $numbers = app(ListMetaPhoneNumbers::class)->handle();

    expect($numbers)->toBe([
        ['id' => '100000000000001', 'phone' => '+5511999990001', 'formatted_phone' => '+55 (11) 99999-0001', 'mark' => ListMetaPhoneNumbers::REGISTRABLE, 'reason' => null],
        ['id' => '100000000000002', 'phone' => '+5511999990002', 'formatted_phone' => '+55 (11) 99999-0002', 'mark' => ListMetaPhoneNumbers::REGISTRABLE, 'reason' => null],
        ['id' => '100000000000003', 'phone' => '+552133330003', 'formatted_phone' => '+55 (21) 3333-0003', 'mark' => ListMetaPhoneNumbers::REGISTRABLE, 'reason' => null],
    ])->and($fake->reads)->toBe(1);
});

it('marks as not registrable, with the reason, a number whose phone is not recognised', function () {
    storeWhatsappCredentials();
    useFakeAccountApi(FakeWhatsappAccountApi::returning([new MetaPhoneNumber('100000000000001', '12')]));

    $numbers = app(ListMetaPhoneNumbers::class)->handle();

    expect($numbers[0]['mark'])->toBe(ListMetaPhoneNumbers::NOT_REGISTRABLE)
        ->and($numbers[0]['reason'])->toBe(ListMetaPhoneNumbers::UNKNOWN_PHONE)
        ->and($numbers[0]['phone'])->toBeNull();
});

it('creates only the chosen number, with the id and the canonical phone of Meta, and records it centrally', function () {
    storeWhatsappCredentials();
    useFakeAccountApi(FakeWhatsappAccountApi::returning(threeMetaNumbers()));

    $created = app(ImportMetaPhoneNumbers::class)->handle(['100000000000002']);

    $number = WhatsappNumber::query()->sole();

    expect($created)->toBe(1)
        ->and($number->phone_number_id)->toBe('100000000000002')
        ->and($number->phone)->toBe('+5511999990002')
        ->and($number->label)->toBe('+55 (11) 99999-0002')
        ->and($number->is_active)->toBeTrue()
        ->and($number->is_default)->toBeTrue()
        ->and(centralNumberOwners())->toBe(['100000000000002' => tenant()?->getTenantKey()]);
});

it('makes only the first number of the company the default', function () {
    storeWhatsappCredentials();
    useFakeAccountApi(FakeWhatsappAccountApi::returning(threeMetaNumbers()));
    $existing = WhatsappNumber::factory()->default()->create(['phone' => '+5511988880000', 'phone_number_id' => '100000000000009']);

    $created = app(ImportMetaPhoneNumbers::class)->handle(['100000000000001', '100000000000003']);

    expect($created)->toBe(2)
        ->and(WhatsappNumber::query()->where('is_default', true)->pluck('id')->all())->toBe([$existing->id]);
});

it('ignores an id that did not come from Meta', function () {
    storeWhatsappCredentials();
    useFakeAccountApi(FakeWhatsappAccountApi::returning(threeMetaNumbers()));

    $created = app(ImportMetaPhoneNumbers::class)->handle(['100000000000099']);

    expect($created)->toBe(0)
        ->and(WhatsappNumber::query()->count())->toBe(0)
        ->and(centralNumberOwners())->toBe([]);
});

it('marks what is already registered, by id or by phone, and does not create it again when chosen anyway', function () {
    storeWhatsappCredentials();
    useFakeAccountApi(FakeWhatsappAccountApi::returning(threeMetaNumbers()));
    app(RegisterWhatsappNumber::class)->handle(['label' => 'Principal', 'phone' => '(11) 99999-0001', 'phone_number_id' => '100000000000001', 'is_active' => true]);
    WhatsappNumber::factory()->create(['phone' => '+5511999990002', 'phone_number_id' => '100000000000088']);

    $marks = array_column(app(ListMetaPhoneNumbers::class)->handle(), 'mark', 'id');

    expect($marks)->toBe([
        '100000000000001' => ListMetaPhoneNumbers::REGISTERED,
        '100000000000002' => ListMetaPhoneNumbers::REGISTERED,
        '100000000000003' => ListMetaPhoneNumbers::REGISTRABLE,
    ]);

    $created = app(ImportMetaPhoneNumbers::class)->handle(['100000000000001', '100000000000002']);

    expect($created)->toBe(0)
        ->and(WhatsappNumber::query()->count())->toBe(2);
});

it('refuses an id another company owns with TAKEN and does not create it', function () {
    storeWhatsappCredentials();
    useFakeAccountApi(FakeWhatsappAccountApi::returning(threeMetaNumbers()));
    $other = centralNumberOwnedByAnotherCompany('100000000000001');

    expect(fn () => app(ImportMetaPhoneNumbers::class)->handle(['100000000000001']))
        ->toThrow(WhatsappActionNotAllowed::class, WhatsappNumberRegistry::TAKEN);

    expect(WhatsappNumber::query()->count())->toBe(0)
        ->and(centralNumberOwners())->toBe(['100000000000001' => $other->id]);
});

it('does not call Meta without the token or the account and points to the settings screen', function (Closure $arrange, string $field) {
    $arrange();
    $fake = useFakeAccountApi(FakeWhatsappAccountApi::returning(threeMetaNumbers()));

    expect(fn () => app(ListMetaPhoneNumbers::class)->handle())
        ->toThrow(WhatsappActionNotAllowed::class, 'Configurações → WhatsApp');
    expect(fn () => app(ImportMetaPhoneNumbers::class)->handle(['100000000000001']))
        ->toThrow(WhatsappActionNotAllowed::class, $field);

    expect($fake->reads)->toBe(0)
        ->and(WhatsappNumber::query()->count())->toBe(0)
        ->and(centralNumberOwners())->toBe([]);
})->with([
    'sem token' => [fn () => TenantSettings::setWhatsappBusinessAccountId('200000000000001'), WhatsappAccountApi::FIELD_TOKEN],
    'sem conta' => [fn () => useWhatsappToken('tok-teste-123'), WhatsappAccountApi::FIELD_ACCOUNT],
]);

it('gives the reason of Meta in Portuguese, without the token, and creates nothing when Meta fails', function (FakeWhatsappAccountApi $fake, string $message) {
    storeWhatsappCredentials();
    useFakeAccountApi($fake);

    expect(fn () => app(ListMetaPhoneNumbers::class)->handle())
        ->toThrow(WhatsappActionNotAllowed::class, $message);

    try {
        app(ImportMetaPhoneNumbers::class)->handle(['100000000000001']);
        $this->fail('The import should have been refused.');
    } catch (WhatsappActionNotAllowed $exception) {
        expect($exception->getMessage())->toContain($message)
            ->and($exception->getMessage())->not->toContain('tok-teste-123')
            ->and($exception->getMessage())->not->toContain('Falha inesperada do cliente');
    }

    expect(WhatsappNumber::query()->count())->toBe(0)
        ->and(centralNumberOwners())->toBe([]);
})->with([
    'token recusado' => [fn () => FakeWhatsappAccountApi::failing(WhatsappAccountFailure::InvalidToken, 'Detalhe da Meta 123'), WhatsappAccountFailure::InvalidToken->message()],
    'falha inesperada' => [fn () => FakeWhatsappAccountApi::breaking(), WhatsappAccountFailure::Other->message()],
]);
