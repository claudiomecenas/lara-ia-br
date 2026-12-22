<?php

use App\Models\Setting;
use App\Support\TenantSettings;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * @return array{account: ?string, token: ?string, secret: ?string}
 */
function whatsappCredentials(): array
{
    return [
        'account' => TenantSettings::whatsappBusinessAccountId(),
        'token' => TenantSettings::whatsappToken(),
        'secret' => TenantSettings::whatsappAppSecret(),
    ];
}

it('has no WhatsApp credential and no verification code until one is stored', function () {
    expect(whatsappCredentials())->toBe(['account' => null, 'token' => null, 'secret' => null])
        ->and(TenantSettings::whatsappVerifyToken())->toBeNull()
        ->and(Setting::query()->whereNot('key', TenantSettings::AI_ENABLED)->count())->toBe(0);
});

it('keeps each of the three credentials on its own', function (array $stored) {
    if ($stored['account'] !== null) {
        TenantSettings::setWhatsappBusinessAccountId($stored['account']);
    }
    if ($stored['token'] !== null) {
        TenantSettings::setWhatsappToken($stored['token']);
    }
    if ($stored['secret'] !== null) {
        TenantSettings::setWhatsappAppSecret($stored['secret']);
    }

    expect(whatsappCredentials())->toBe($stored)
        ->and(Setting::query()->whereNot('key', TenantSettings::AI_ENABLED)->count())->toBe(count(array_filter($stored)));
})->with([
    'only the account' => [['account' => '200000000000001', 'token' => null, 'secret' => null]],
    'only the token' => [['account' => null, 'token' => 'tok-teste-123', 'secret' => null]],
    'only the app secret' => [['account' => null, 'token' => null, 'secret' => 'seg-teste-456']],
    'account and token' => [['account' => '200000000000001', 'token' => 'tok-teste-123', 'secret' => null]],
    'the three' => [['account' => '200000000000001', 'token' => 'tok-teste-123', 'secret' => 'seg-teste-456']],
]);

it('stores the token and the app secret encrypted at rest', function (string $key, string $plain, Closure $write, Closure $read) {
    $write($plain);

    $raw = DB::table('settings')->where('key', $key)->value('value');

    expect($raw)->toBeString()
        ->not->toBe($plain)
        ->not->toContain($plain)
        ->and(Crypt::decryptString($raw))->toBe($plain)
        ->and($read())->toBe($plain);
})->with([
    'token' => ['whatsapp_token', 'tok-teste-123', fn (string $value) => TenantSettings::setWhatsappToken($value), fn (): ?string => TenantSettings::whatsappToken()],
    'app secret' => ['whatsapp_app_secret', 'seg-teste-456', fn (string $value) => TenantSettings::setWhatsappAppSecret($value), fn (): ?string => TenantSettings::whatsappAppSecret()],
]);

it('keeps the account and the verification code as plain text', function () {
    TenantSettings::setWhatsappBusinessAccountId('200000000000001');
    TenantSettings::setWhatsappVerifyToken('codigo-de-verificacao-inventado');

    expect(DB::table('settings')->where('key', 'whatsapp_business_account_id')->value('value'))->toBe('200000000000001')
        ->and(DB::table('settings')->where('key', 'whatsapp_verify_token')->value('value'))->toBe('codigo-de-verificacao-inventado')
        ->and(TenantSettings::whatsappVerifyToken())->toBe('codigo-de-verificacao-inventado');
});

it('counts a token or an app secret the application key cannot read as absent', function () {
    Setting::query()->create(['key' => 'whatsapp_token', 'value' => 'token-gravado-sem-cifra']);
    Setting::query()->create(['key' => 'whatsapp_app_secret', 'value' => 'segredo-gravado-sem-cifra']);

    expect(TenantSettings::whatsappToken())->toBeNull()
        ->and(TenantSettings::whatsappAppSecret())->toBeNull();
});

it('counts an empty stored value as absent', function () {
    Setting::query()->create(['key' => 'whatsapp_business_account_id', 'value' => '']);
    Setting::query()->create(['key' => 'whatsapp_verify_token', 'value' => '']);
    Setting::query()->create(['key' => 'whatsapp_token', 'value' => Crypt::encryptString('')]);

    expect(TenantSettings::whatsappBusinessAccountId())->toBeNull()
        ->and(TenantSettings::whatsappVerifyToken())->toBeNull()
        ->and(TenantSettings::whatsappToken())->toBeNull();
});

it('replaces a credential in the same row, valid on the next read', function () {
    TenantSettings::setWhatsappToken('tok-teste-123');
    TenantSettings::setWhatsappToken('tok-teste-789');

    expect(TenantSettings::whatsappToken())->toBe('tok-teste-789')
        ->and(Setting::query()->where('key', 'whatsapp_token')->count())->toBe(1);
});

it('uses the helpers of the suite to store the token and the app secret', function () {
    useWhatsappToken();
    useWhatsappAppSecret();

    expect(TenantSettings::whatsappToken())->toBe('tok-teste-123')
        ->and(TenantSettings::whatsappAppSecret())->toBe('seg-teste-456');

    useWhatsappToken('tok-outro');
    useWhatsappAppSecret('seg-outro');

    expect(TenantSettings::whatsappToken())->toBe('tok-outro')
        ->and(TenantSettings::whatsappAppSecret())->toBe('seg-outro');
});

it('has the four absent outside of a company', function () {
    TenantSettings::setWhatsappBusinessAccountId('200000000000001');
    TenantSettings::setWhatsappToken('tok-teste-123');
    TenantSettings::setWhatsappAppSecret('seg-teste-456');
    TenantSettings::setWhatsappVerifyToken('codigo-de-verificacao-inventado');

    tenancy()->end();

    expect(whatsappCredentials())->toBe(['account' => null, 'token' => null, 'secret' => null])
        ->and(TenantSettings::whatsappVerifyToken())->toBeNull();
});

it('refuses to store any of the four outside of a company', function (Closure $write) {
    tenancy()->end();

    expect($write)->toThrow(RuntimeException::class, 'Nenhuma empresa iniciada para gravar a configuração.');
})->with([
    'account' => [fn () => TenantSettings::setWhatsappBusinessAccountId('200000000000001')],
    'token' => [fn () => TenantSettings::setWhatsappToken('tok-teste-123')],
    'app secret' => [fn () => TenantSettings::setWhatsappAppSecret('seg-teste-456')],
    'verification code' => [fn () => TenantSettings::setWhatsappVerifyToken('codigo-de-verificacao-inventado')],
]);

it('refuses an empty value, so nothing stored is erased', function (Closure $write, Closure $read, string $kept) {
    $write($kept);

    expect(fn () => $write(''))->toThrow(InvalidArgumentException::class)
        ->and($read())->toBe($kept);
})->with([
    'account' => [fn (string $value) => TenantSettings::setWhatsappBusinessAccountId($value), fn (): ?string => TenantSettings::whatsappBusinessAccountId(), '200000000000001'],
    'token' => [fn (string $value) => TenantSettings::setWhatsappToken($value), fn (): ?string => TenantSettings::whatsappToken(), 'tok-teste-123'],
    'app secret' => [fn (string $value) => TenantSettings::setWhatsappAppSecret($value), fn (): ?string => TenantSettings::whatsappAppSecret(), 'seg-teste-456'],
    'verification code' => [fn (string $value) => TenantSettings::setWhatsappVerifyToken($value), fn (): ?string => TenantSettings::whatsappVerifyToken(), 'codigo-de-verificacao-inventado'],
]);

it('keeps the token and the app secret out of the trace of an exception', function (string $method, string $plain) {
    tenancy()->end();

    try {
        TenantSettings::{$method}($plain);
        $this->fail('A gravação fora de empresa deveria ter sido recusada.');
    } catch (RuntimeException $exception) {
        expect(json_encode($exception->getTrace(), JSON_PARTIAL_OUTPUT_ON_ERROR))->not->toContain($plain)
            ->and($exception->getTraceAsString())->not->toContain($plain);
    }
})->with([
    'token' => ['setWhatsappToken', 'tok-teste-123'],
    'app secret' => ['setWhatsappAppSecret', 'seg-teste-456'],
]);

it('reads the configurations without the cache', function () {
    expect((string) file_get_contents(app_path('Support/TenantSettings.php')))
        ->not->toContain('Cache')
        ->not->toContain('cache(');
});
