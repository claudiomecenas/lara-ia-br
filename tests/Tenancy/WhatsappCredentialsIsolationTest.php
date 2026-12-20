<?php

use App\Support\TenantSettings;
use Illuminate\Support\Facades\DB;

test('the credentials saved in a do not exist in b', function () {
    inTenant($this->a, function (): void {
        TenantSettings::setWhatsappBusinessAccountId('200000000000001');
        useWhatsappToken('tok-teste-123');
        useWhatsappAppSecret('seg-teste-456');
    });

    $read = fn (): array => [
        'rows' => DB::table('settings')->count(),
        'account' => TenantSettings::whatsappBusinessAccountId(),
        'token' => TenantSettings::whatsappToken(),
        'secret' => TenantSettings::whatsappAppSecret(),
    ];

    expect(inTenant($this->a, $read))->toBe(['rows' => 3, 'account' => '200000000000001', 'token' => 'tok-teste-123', 'secret' => 'seg-teste-456'])
        ->and(inTenant($this->b, $read))->toBe(['rows' => 0, 'account' => null, 'token' => null, 'secret' => null])
        ->and(tenant())->toBeNull()
        ->and(TenantSettings::whatsappToken())->toBeNull();
});

test('each company keeps its own credentials when both have them', function () {
    inTenant($this->a, function (): void {
        TenantSettings::setWhatsappBusinessAccountId('200000000000001');
        useWhatsappToken('tok-de-a');
        useWhatsappAppSecret('seg-de-a');
    });

    inTenant($this->b, function (): void {
        TenantSettings::setWhatsappBusinessAccountId('200000000000002');
        useWhatsappToken('tok-de-b');
        useWhatsappAppSecret('seg-de-b');
    });

    inTenant($this->a, fn () => useWhatsappToken('tok-novo-de-a'));

    $read = fn (): array => [TenantSettings::whatsappBusinessAccountId(), TenantSettings::whatsappToken(), TenantSettings::whatsappAppSecret()];

    expect(inTenant($this->a, $read))->toBe(['200000000000001', 'tok-novo-de-a', 'seg-de-a'])
        ->and(inTenant($this->b, $read))->toBe(['200000000000002', 'tok-de-b', 'seg-de-b']);
});

test('the verification codes of a and b are independent', function () {
    inTenant($this->a, fn () => TenantSettings::setWhatsappVerifyToken('codigo-de-a'));

    expect(inTenant($this->b, fn (): ?string => TenantSettings::whatsappVerifyToken()))->toBeNull();

    inTenant($this->b, fn () => TenantSettings::setWhatsappVerifyToken('codigo-de-b'));
    inTenant($this->a, fn () => TenantSettings::setWhatsappVerifyToken('codigo-novo-de-a'));

    expect(inTenant($this->a, fn (): ?string => TenantSettings::whatsappVerifyToken()))->toBe('codigo-novo-de-a')
        ->and(inTenant($this->b, fn (): ?string => TenantSettings::whatsappVerifyToken()))->toBe('codigo-de-b');
});
