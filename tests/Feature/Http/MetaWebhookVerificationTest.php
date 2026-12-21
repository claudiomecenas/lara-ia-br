<?php

use App\Actions\Whatsapp\RotateWhatsappVerifyToken;
use App\Support\TenantSettings;

/**
 * The query Meta sends to confirm the webhook of a company: `hub.mode`, `hub.verify_token` and `hub.challenge`.
 *
 * @param  array<string, string>  $query
 */
function metaVerificationUrl(array $query): string
{
    return route('webhooks.whatsapp', absolute: false).'?'.http_build_query($query);
}

it('answers the challenge in plain text with the verification code of the company', function () {
    TenantSettings::setWhatsappVerifyToken('codigo-da-empresa');

    $response = $this->get(metaVerificationUrl([
        'hub.mode' => 'subscribe',
        'hub.verify_token' => 'codigo-da-empresa',
        'hub.challenge' => '1158201444',
    ]));

    $response->assertOk();

    expect($response->getContent())->toBe('1158201444')
        ->and((string) $response->headers->get('Content-Type'))->toStartWith('text/plain');
});

it('refuses without the challenge', function (?string $storedCode, array $query) {
    if ($storedCode !== null) {
        TenantSettings::setWhatsappVerifyToken($storedCode);
    }

    $response = $this->get(metaVerificationUrl([...$query, 'hub.challenge' => '1158201444']));

    $response->assertForbidden();

    expect($response->getContent())->toBe('');
})->with([
    'code missing' => ['codigo-da-empresa', ['hub.mode' => 'subscribe']],
    'wrong code' => ['codigo-da-empresa', ['hub.mode' => 'subscribe', 'hub.verify_token' => 'codigo-errado']],
    'empty code' => ['codigo-da-empresa', ['hub.mode' => 'subscribe', 'hub.verify_token' => '']],
    'mode other than subscribe' => ['codigo-da-empresa', ['hub.mode' => 'unsubscribe', 'hub.verify_token' => 'codigo-da-empresa']],
    'mode missing' => ['codigo-da-empresa', ['hub.verify_token' => 'codigo-da-empresa']],
    'company without a code' => [null, ['hub.mode' => 'subscribe', 'hub.verify_token' => 'codigo-da-empresa']],
]);

it('stops accepting the old code once it is rotated', function () {
    TenantSettings::setWhatsappVerifyToken('codigo-antigo');

    $newCode = app(RotateWhatsappVerifyToken::class)->handle();

    $this->get(metaVerificationUrl(['hub.mode' => 'subscribe', 'hub.verify_token' => 'codigo-antigo', 'hub.challenge' => '42']))
        ->assertForbidden();

    $response = $this->get(metaVerificationUrl(['hub.mode' => 'subscribe', 'hub.verify_token' => $newCode, 'hub.challenge' => '42']));

    $response->assertOk();
    expect($response->getContent())->toBe('42');
});

it('is a public route outside of the integrations API, with no session and no API secret', function () {
    TenantSettings::setWhatsappVerifyToken('codigo-da-empresa');

    $response = $this->get(metaVerificationUrl([
        'hub.mode' => 'subscribe',
        'hub.verify_token' => 'codigo-da-empresa',
        'hub.challenge' => '7',
    ]));

    $response->assertOk();

    expect(route('webhooks.whatsapp', absolute: false))->toBe('/webhooks/whatsapp')
        ->not->toStartWith('/api/integrations/')
        ->and($response->headers->getCookies())->toBe([]);
});
