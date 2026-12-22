<?php

use App\Models\Setting;
use App\Support\TenantSettings;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

it('stores the integration secret encrypted at rest and reads it back through the application', function () {
    TenantSettings::setIntegrationSecret('segredo-em-texto');

    $raw = DB::table('settings')->where('key', 'integration_secret')->value('value');

    expect($raw)->toBeString()
        ->not->toBe('segredo-em-texto')
        ->not->toContain('segredo-em-texto')
        ->and(Crypt::decryptString($raw))->toBe('segredo-em-texto')
        ->and(TenantSettings::integrationSecret())->toBe('segredo-em-texto');
});

it('has no integration secret until one is stored', function () {
    expect(TenantSettings::integrationSecret())->toBeNull()
        ->and(Setting::query()->whereNot('key', TenantSettings::AI_ENABLED)->count())->toBe(0);
});

it('replaces the secret in the same row, so the old one stops being read', function () {
    TenantSettings::setIntegrationSecret('primeiro');
    TenantSettings::setIntegrationSecret('segundo');

    expect(TenantSettings::integrationSecret())->toBe('segundo')
        ->and(Setting::query()->where('key', 'integration_secret')->count())->toBe(1);
});

it('removes the secret when given nothing', function (?string $nothing) {
    TenantSettings::setIntegrationSecret('segredo-em-texto');
    TenantSettings::setIntegrationSecret($nothing);

    expect(TenantSettings::integrationSecret())->toBeNull()
        ->and(Setting::query()->where('key', 'integration_secret')->exists())->toBeFalse();
})->with(['null' => null, 'empty text' => '']);

it('counts a value the application key cannot read as no secret', function () {
    Setting::query()->create(['key' => 'integration_secret', 'value' => 'segredo-gravado-sem-cifra']);

    expect(TenantSettings::integrationSecret())->toBeNull();
});

it('uses America/Sao_Paulo while no timezone is stored', function () {
    expect(TenantSettings::displayTimezone())->toBe('America/Sao_Paulo')
        ->and(Setting::query()->where('key', 'display_timezone')->exists())->toBeFalse();
});

it('reads the stored timezone, kept as plain text', function () {
    TenantSettings::setDisplayTimezone('America/Manaus');

    expect(TenantSettings::displayTimezone())->toBe('America/Manaus')
        ->and(DB::table('settings')->where('key', 'display_timezone')->value('value'))->toBe('America/Manaus');
});

it('has no secret and the default timezone outside of a company', function () {
    TenantSettings::setIntegrationSecret('segredo-em-texto');
    TenantSettings::setDisplayTimezone('America/Manaus');

    tenancy()->end();

    expect(TenantSettings::integrationSecret())->toBeNull()
        ->and(TenantSettings::displayTimezone())->toBe('America/Sao_Paulo');
});

it('refuses a second row for the same key', function () {
    Setting::query()->create(['key' => 'display_timezone', 'value' => 'America/Manaus']);

    expect(DB::table('pg_indexes')->where('tablename', 'settings')->where('indexname', 'settings_key_unique')->value('indexdef'))
        ->toBeString()->toContain('UNIQUE')->toContain('(key)')
        ->and(fn () => DB::table('settings')->insert(['key' => 'display_timezone', 'value' => 'America/Recife']))
        ->toThrow(QueryException::class);
});

it('refuses to store a configuration outside of a company', function () {
    tenancy()->end();

    expect(fn () => TenantSettings::setDisplayTimezone('America/Manaus'))
        ->toThrow(RuntimeException::class, 'Nenhuma empresa iniciada para gravar a configuração.');
});
