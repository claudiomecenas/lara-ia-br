<?php

use App\Actions\Whatsapp\RegisterWhatsappNumber;
use App\Actions\Whatsapp\UpdateWhatsappNumber;
use App\Actions\Whatsapp\WhatsappActionNotAllowed;
use App\Models\WhatsappNumber;
use App\Support\WhatsappNumberRegistry;

function registeredNumber(string $phoneNumberId = '100000000000001'): WhatsappNumber
{
    return app(RegisterWhatsappNumber::class)->handle([
        'label' => 'Principal',
        'phone' => '(11) 99999-0100',
        'phone_number_id' => $phoneNumberId,
        'is_active' => true,
        'is_default' => false,
    ]);
}

it('moves the central row from the old id to the new one when the id changes', function () {
    $number = registeredNumber('100000000000001');

    $updated = app(UpdateWhatsappNumber::class)->handle($number, ['phone_number_id' => '100000000000002', 'label' => 'Campanhas']);

    expect($updated->phone_number_id)->toBe('100000000000002')
        ->and($updated->label)->toBe('Campanhas')
        ->and($number->fresh()?->phone_number_id)->toBe('100000000000002')
        ->and(centralNumberOwners())->toBe(['100000000000002' => tenant()?->getTenantKey()]);
});

it('does not touch the central table when the id stays', function (array $data) {
    $number = registeredNumber();
    $queries = [];
    WhatsappNumberRegistry::connection()->listen(function ($query) use (&$queries): void {
        if (str_contains($query->sql, 'whatsapp_number_owners')) {
            $queries[] = $query->sql;
        }
    });

    $updated = app(UpdateWhatsappNumber::class)->handle($number, $data);

    expect($queries)->toBe([])
        ->and($updated->is_active)->toBe($data['is_active'] ?? true)
        ->and(centralNumberOwners())->toBe(['100000000000001' => tenant()?->getTenantKey()]);
})->with([
    'deactivating' => [['is_active' => false]],
    'same id and new phone' => [['phone_number_id' => '100000000000001', 'phone' => '11 98888-0100']],
]);

it('keeps the phone canonical', function () {
    $number = registeredNumber();

    expect(app(UpdateWhatsappNumber::class)->handle($number, ['phone' => '(21) 98888-0200'])->phone)->toBe('+5521988880200');
});

it('refuses a new id of another company with TAKEN and changes nothing', function () {
    $number = registeredNumber('100000000000001');
    $other = centralNumberOwnedByAnotherCompany('100000000000002');

    expect(fn () => app(UpdateWhatsappNumber::class)->handle($number, ['phone_number_id' => '100000000000002', 'label' => 'Outro']))
        ->toThrow(WhatsappActionNotAllowed::class, WhatsappNumberRegistry::TAKEN);

    expect($number->fresh()?->only(['phone_number_id', 'label']))->toBe(['phone_number_id' => '100000000000001', 'label' => 'Principal'])
        ->and(centralNumberOwners())->toBe(['100000000000001' => tenant()?->getTenantKey(), '100000000000002' => $other->id]);
});

it('refuses an id that is not made of 1 to 40 digits', function () {
    $number = registeredNumber();

    expect(fn () => app(UpdateWhatsappNumber::class)->handle($number, ['phone_number_id' => 'abc']))
        ->toThrow(WhatsappActionNotAllowed::class, RegisterWhatsappNumber::INVALID_ID);

    expect($number->fresh()?->phone_number_id)->toBe('100000000000001');
});

it('keeps the old central row when the write of the company fails', function () {
    $number = registeredNumber('100000000000001');

    expect(fn () => app(UpdateWhatsappNumber::class)->handle($number, ['phone_number_id' => '100000000000002', 'phone' => '123']))
        ->toThrow(InvalidArgumentException::class);

    expect($number->fresh()?->phone_number_id)->toBe('100000000000001')
        ->and(centralNumberOwners())->toBe(['100000000000001' => tenant()?->getTenantKey()]);
});

it('keeps the number as it was when the central write fails', function () {
    $number = registeredNumber('100000000000001');
    failCentralStatement('delete from "whatsapp_number_owners"');

    expect(fn () => app(UpdateWhatsappNumber::class)->handle($number, ['phone_number_id' => '100000000000002']))
        ->toThrow(RuntimeException::class, 'Falha forçada no banco central.');

    expect($number->fresh()?->phone_number_id)->toBe('100000000000001')
        ->and(centralNumberOwners())->toBe(['100000000000001' => tenant()?->getTenantKey()]);
});
