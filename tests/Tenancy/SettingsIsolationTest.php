<?php

use App\Support\TenantSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

test('a configuration stored in one company does not exist in the other', function () {
    inTenant($this->a, function (): void {
        TenantSettings::setIntegrationSecret('segredo-de-a');
        TenantSettings::setDisplayTimezone('America/Manaus');
    });

    $read = fn (): array => [
        'rows' => DB::table('settings')->count(),
        'secret' => TenantSettings::integrationSecret(),
        'timezone' => TenantSettings::displayTimezone(),
    ];

    expect(inTenant($this->a, $read))->toBe(['rows' => 2, 'secret' => 'segredo-de-a', 'timezone' => 'America/Manaus'])
        ->and(inTenant($this->b, $read))->toBe(['rows' => 0, 'secret' => null, 'timezone' => 'America/Sao_Paulo'])
        ->and(tenant())->toBeNull()
        ->and(Schema::connection(config('tenancy.database.central_connection'))->hasTable('settings'))->toBeFalse();
});

test('each company keeps its own secret and its own timezone', function () {
    inTenant($this->a, function (): void {
        TenantSettings::setIntegrationSecret('segredo-de-a');
        TenantSettings::setDisplayTimezone('America/Manaus');
    });

    inTenant($this->b, function (): void {
        TenantSettings::setIntegrationSecret('segredo-de-b');
        TenantSettings::setDisplayTimezone('America/Recife');
    });

    inTenant($this->a, fn () => TenantSettings::setIntegrationSecret(null));

    expect(inTenant($this->a, fn (): ?string => TenantSettings::integrationSecret()))->toBeNull()
        ->and(inTenant($this->a, fn (): string => TenantSettings::displayTimezone()))->toBe('America/Manaus')
        ->and(inTenant($this->b, fn (): ?string => TenantSettings::integrationSecret()))->toBe('segredo-de-b')
        ->and(inTenant($this->b, fn (): string => TenantSettings::displayTimezone()))->toBe('America/Recife');
});

test('the configurations of a test do not reach the next one', function (int $round) {
    expect(inTenant($this->a, fn (): int => DB::table('settings')->count()))->toBe(0);

    inTenant($this->a, fn () => TenantSettings::setIntegrationSecret('segredo-de-a'));
})->with([1, 2]);
