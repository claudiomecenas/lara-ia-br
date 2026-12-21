<?php

use App\Actions\Whatsapp\DeleteWhatsappNumber;
use App\Actions\Whatsapp\RegisterWhatsappNumber;
use App\Actions\Whatsapp\WhatsappActionNotAllowed;
use App\Models\Conversation;
use App\Models\WhatsappNumber;
use App\Models\WhatsappTemplate;

function numberToDelete(): WhatsappNumber
{
    return app(RegisterWhatsappNumber::class)->handle([
        'label' => 'Principal',
        'phone' => '(11) 99999-0100',
        'phone_number_id' => '100000000000001',
        'is_active' => true,
        'is_default' => false,
    ]);
}

it('deletes the number and frees its id', function () {
    $number = numberToDelete();

    app(DeleteWhatsappNumber::class)->handle($number);

    expect(WhatsappNumber::query()->count())->toBe(0)
        ->and(centralNumberOwners())->toBe([]);
});

it('deletes a number that has no central row', function () {
    $number = WhatsappNumber::factory()->create();

    app(DeleteWhatsappNumber::class)->handle($number);

    expect(WhatsappNumber::query()->count())->toBe(0);
});

it('never frees the row of another company with the same id', function () {
    $number = WhatsappNumber::factory()->create(['phone_number_id' => '100000000000009']);
    $other = centralNumberOwnedByAnotherCompany('100000000000009');

    app(DeleteWhatsappNumber::class)->handle($number);

    expect(centralNumberOwners())->toBe(['100000000000009' => $other->id]);
});

it('refuses a number in use and keeps it and its central row', function (string $use) {
    $number = numberToDelete();
    $use === 'conversation'
        ? Conversation::factory()->create(['whatsapp_number_id' => $number->id])
        : WhatsappTemplate::factory()->create(['whatsapp_number_id' => $number->id]);

    expect(fn () => app(DeleteWhatsappNumber::class)->handle($number))
        ->toThrow(WhatsappActionNotAllowed::class, DeleteWhatsappNumber::IN_USE);

    expect(WhatsappNumber::query()->count())->toBe(1)
        ->and(centralNumberOwners())->toBe(['100000000000001' => tenant()?->getTenantKey()]);
})->with(['conversation', 'template']);

it('keeps the central row when the delete in the company fails', function () {
    $number = numberToDelete();
    WhatsappNumber::deleting(fn () => throw new RuntimeException('Falha forçada na empresa.'));

    expect(fn () => app(DeleteWhatsappNumber::class)->handle($number))->toThrow(RuntimeException::class, 'Falha forçada na empresa.');

    expect(WhatsappNumber::query()->count())->toBe(1)
        ->and(centralNumberOwners())->toBe(['100000000000001' => tenant()?->getTenantKey()]);
});

it('keeps the number when the central write fails', function () {
    $number = numberToDelete();
    failCentralStatement('delete from "whatsapp_number_owners"');

    expect(fn () => app(DeleteWhatsappNumber::class)->handle($number))->toThrow(RuntimeException::class, 'Falha forçada no banco central.');

    expect(WhatsappNumber::query()->count())->toBe(1)
        ->and(centralNumberOwners())->toBe(['100000000000001' => tenant()?->getTenantKey()]);
});
