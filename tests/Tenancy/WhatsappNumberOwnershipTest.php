<?php

use App\Actions\Whatsapp\DeleteWhatsappNumber;
use App\Actions\Whatsapp\RegisterWhatsappNumber;
use App\Actions\Whatsapp\UpdateWhatsappNumber;
use App\Actions\Whatsapp\WhatsappActionNotAllowed;
use App\Models\WhatsappNumber;
use App\Support\TenantUrl;
use App\Support\WhatsappNumberRegistry;

/**
 * Registers the number with the given id in the started company.
 */
function registerNumberIn(string $phoneNumberId, string $phone = '(11) 99999-0100'): WhatsappNumber
{
    return app(RegisterWhatsappNumber::class)->handle(['label' => 'Principal', 'phone' => $phone, 'phone_number_id' => $phoneNumberId, 'is_active' => true]);
}

/**
 * Tries to register the id in the started company: the refusal message, or null when it was registered.
 */
function refusalToRegister(string $phoneNumberId): ?string
{
    try {
        registerNumberIn($phoneNumberId, '(21) 98888-0200');

        return null;
    } catch (WhatsappActionNotAllowed $exception) {
        return $exception->getMessage();
    }
}

test('a number of a cannot be registered in b', function () {
    inTenant($this->a, fn () => registerNumberIn('100000000000001'));

    $refusal = inTenant($this->b, fn () => refusalToRegister('100000000000001'));

    expect($refusal)->toBe(WhatsappNumberRegistry::TAKEN)
        ->not->toContain($this->a->name)
        ->not->toContain(TenantUrl::host($this->a->id))
        ->not->toMatch('/\\b'.$this->a->id.'\\b/')
        ->and(inTenant($this->b, fn () => WhatsappNumber::query()->count()))->toBe(0)
        ->and(inTenant($this->b, fn () => WhatsappNumberRegistry::isTakenByAnother('100000000000001')))->toBeTrue()
        ->and(inTenant($this->a, fn () => WhatsappNumberRegistry::isTakenByAnother('100000000000001')))->toBeFalse()
        ->and(centralNumberOwners())->toBe(['100000000000001' => $this->a->id]);
});

test('after a changes the id of its number, the old id may go to b and the new one may not', function () {
    inTenant($this->a, function (): void {
        $number = registerNumberIn('100000000000001');
        app(UpdateWhatsappNumber::class)->handle($number, ['phone_number_id' => '100000000000002']);
    });

    expect(inTenant($this->b, fn () => refusalToRegister('100000000000002')))->toBe(WhatsappNumberRegistry::TAKEN)
        ->and(inTenant($this->b, fn () => refusalToRegister('100000000000001')))->toBeNull()
        ->and(centralNumberOwners())->toBe(['100000000000001' => $this->b->id, '100000000000002' => $this->a->id]);
});

test('a number of a only deactivated still keeps b out', function () {
    inTenant($this->a, function (): void {
        $number = registerNumberIn('100000000000001');
        app(UpdateWhatsappNumber::class)->handle($number, ['is_active' => false]);
    });

    expect(inTenant($this->b, fn () => refusalToRegister('100000000000001')))->toBe(WhatsappNumberRegistry::TAKEN)
        ->and(centralNumberOwners())->toBe(['100000000000001' => $this->a->id]);
});

test('once a deletes the number, b registers it', function () {
    inTenant($this->a, fn () => app(DeleteWhatsappNumber::class)->handle(registerNumberIn('100000000000001')));

    expect(inTenant($this->b, fn () => refusalToRegister('100000000000001')))->toBeNull()
        ->and(inTenant($this->b, fn () => WhatsappNumber::query()->value('phone_number_id')))->toBe('100000000000001')
        ->and(centralNumberOwners())->toBe(['100000000000001' => $this->b->id]);
});

test('b cannot free the id a owns', function () {
    inTenant($this->a, fn () => registerNumberIn('100000000000001'));

    inTenant($this->b, fn () => WhatsappNumberRegistry::release('100000000000001'));

    expect(centralNumberOwners())->toBe(['100000000000001' => $this->a->id]);
});
