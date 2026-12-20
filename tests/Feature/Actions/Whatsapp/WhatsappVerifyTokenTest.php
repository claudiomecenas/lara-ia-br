<?php

use App\Actions\Whatsapp\EnsureWhatsappVerifyToken;
use App\Actions\Whatsapp\RotateWhatsappVerifyToken;
use App\Models\Setting;
use App\Support\TenantSettings;
use Illuminate\Support\Str;

it('generates a code of 40 characters when the company has none', function () {
    expect(TenantSettings::whatsappVerifyToken())->toBeNull();

    $code = app(EnsureWhatsappVerifyToken::class)->handle();

    expect($code)->toMatch('/^[A-Za-z0-9]{40}$/')
        ->and(TenantSettings::whatsappVerifyToken())->toBe($code);
});

it('returns the same code every time after that', function () {
    $first = app(EnsureWhatsappVerifyToken::class)->handle();
    $second = app(EnsureWhatsappVerifyToken::class)->handle();

    expect($second)->toBe($first)
        ->and(Setting::query()->where('key', 'whatsapp_verify_token')->count())->toBe(1);
});

it('keeps a code that is already stored', function () {
    TenantSettings::setWhatsappVerifyToken('codigo-de-verificacao-inventado');

    expect(app(EnsureWhatsappVerifyToken::class)->handle())->toBe('codigo-de-verificacao-inventado');
});

it('rotates to another code and the old one is gone', function () {
    $old = app(EnsureWhatsappVerifyToken::class)->handle();

    $new = app(RotateWhatsappVerifyToken::class)->handle();

    expect($new)->toMatch('/^[A-Za-z0-9]{40}$/')
        ->not->toBe($old)
        ->and(TenantSettings::whatsappVerifyToken())->toBe($new)
        ->and(app(EnsureWhatsappVerifyToken::class)->handle())->toBe($new)
        ->and(Setting::query()->where('value', $old)->exists())->toBeFalse()
        ->and(Setting::query()->where('key', 'whatsapp_verify_token')->count())->toBe(1);
});

it('never rotates to the code it already had', function () {
    TenantSettings::setWhatsappVerifyToken(str_repeat('a', 40));
    Str::createRandomStringsUsingSequence([str_repeat('a', 40), str_repeat('b', 40)]);

    try {
        expect(app(RotateWhatsappVerifyToken::class)->handle())->toBe(str_repeat('b', 40));
    } finally {
        Str::createRandomStringsNormally();
    }
});

it('rotates a company that never had a code', function () {
    $code = app(RotateWhatsappVerifyToken::class)->handle();

    expect($code)->toMatch('/^[A-Za-z0-9]{40}$/')
        ->and(TenantSettings::whatsappVerifyToken())->toBe($code);
});

it('takes no company and no person', function (string $action) {
    expect((new ReflectionMethod($action, 'handle'))->getNumberOfParameters())->toBe(0);
})->with([EnsureWhatsappVerifyToken::class, RotateWhatsappVerifyToken::class]);

it('cannot generate a code outside of a company', function (string $action) {
    tenancy()->end();

    expect(fn () => app($action)->handle())
        ->toThrow(RuntimeException::class, 'Nenhuma empresa iniciada para gravar a configuração.');
})->with([EnsureWhatsappVerifyToken::class, RotateWhatsappVerifyToken::class]);
