<?php

use App\Actions\Whatsapp\RegisterWhatsappNumber;
use App\Actions\Whatsapp\WhatsappActionNotAllowed;
use App\Models\WhatsappNumber;
use App\Support\WhatsappNumberRegistry;

/**
 * @return array<string, mixed>
 */
function registerNumberData(array $overrides = []): array
{
    return [
        'label' => 'Principal',
        'phone' => '(11) 99999-0100',
        'phone_number_id' => '100000000000001',
        'is_active' => true,
        'is_default' => true,
        ...$overrides,
    ];
}

it('creates the number with the canonical phone and records its id for the started company', function () {
    $number = app(RegisterWhatsappNumber::class)->handle(registerNumberData());

    expect($number->exists)->toBeTrue()
        ->and($number->phone)->toBe('+5511999990100')
        ->and($number->label)->toBe('Principal')
        ->and($number->is_default)->toBeTrue()
        ->and($number->is_active)->toBeTrue()
        ->and(WhatsappNumber::query()->count())->toBe(1)
        ->and(centralNumberOwners())->toBe(['100000000000001' => tenant()?->getTenantKey()]);
});

it('ignores keys that are not fields of the number', function () {
    $number = app(RegisterWhatsappNumber::class)->handle(registerNumberData(['id' => 999, 'created_at' => '2020-01-01']));

    expect($number->id)->not->toBe(999)
        ->and($number->created_at?->year)->not->toBe(2020);
});

it('refuses an id of another company with TAKEN and writes nothing', function () {
    $other = centralNumberOwnedByAnotherCompany('100000000000001');

    expect(fn () => app(RegisterWhatsappNumber::class)->handle(registerNumberData()))
        ->toThrow(WhatsappActionNotAllowed::class, WhatsappNumberRegistry::TAKEN);

    expect(WhatsappNumber::query()->count())->toBe(0)
        ->and(centralNumberOwners())->toBe(['100000000000001' => $other->id]);
});

it('refuses an id that is not made of 1 to 40 digits and writes nothing', function (string $phoneNumberId) {
    expect(fn () => app(RegisterWhatsappNumber::class)->handle(registerNumberData(['phone_number_id' => $phoneNumberId])))
        ->toThrow(WhatsappActionNotAllowed::class, RegisterWhatsappNumber::INVALID_ID);

    expect(WhatsappNumber::query()->count())->toBe(0)
        ->and(centralNumberOwners())->toBe([]);
})->with(['empty' => '', 'letters' => 'abc123', 'too long' => str_repeat('1', 41)]);

it('leaves no central row when the write of the company fails', function () {
    expect(fn () => app(RegisterWhatsappNumber::class)->handle(registerNumberData(['phone' => '123'])))
        ->toThrow(InvalidArgumentException::class);

    expect(WhatsappNumber::query()->count())->toBe(0)
        ->and(centralNumberOwners())->toBe([]);
});

it('leaves no number in the company when the central write fails', function () {
    failCentralStatement('insert into "whatsapp_number_owners"');

    expect(fn () => app(RegisterWhatsappNumber::class)->handle(registerNumberData()))
        ->toThrow(RuntimeException::class, 'Falha forçada no banco central.');

    expect(WhatsappNumber::query()->count())->toBe(0)
        ->and(centralNumberOwners())->toBe([]);
});
