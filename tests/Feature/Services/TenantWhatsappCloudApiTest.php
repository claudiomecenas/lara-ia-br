<?php

use App\Enums\MessageKind;
use App\Services\Whatsapp\TenantWhatsappCloudApi;
use App\Services\Whatsapp\WhatsappCloudApi;
use App\Services\Whatsapp\WhatsappMediaUnavailable;
use App\Services\Whatsapp\WhatsappSendFailed;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * One answer that serves the five operations: the id of a message, the id of an upload and the address of a media.
 */
function fakeMetaForEveryOperation(): void
{
    Http::fake([
        'graph.facebook.com/*' => Http::response([
            'messages' => [['id' => 'wamid.teste.1']],
            'id' => 'midia-1',
            'url' => 'https://lookaside.test/arquivo-1',
            'mime_type' => 'audio/ogg',
            'file_size' => 5,
        ]),
        'lookaside.test/*' => Http::response('OGG12', 200, ['Content-Type' => 'audio/ogg']),
    ]);
}

/**
 * The `Authorization` header of every request that left, in order.
 *
 * @return list<string>
 */
function sentAuthorizationHeaders(): array
{
    return Http::recorded()
        ->map(fn (array $pair): string => (string) ($pair[0]->header('Authorization')[0] ?? ''))
        ->values()
        ->all();
}

dataset('whatsapp operations', [
    'sendText' => [fn (WhatsappCloudApi $api): mixed => $api->sendText('100000000000001', '5511999990001', 'Oi')],
    'sendTemplate' => [fn (WhatsappCloudApi $api): mixed => $api->sendTemplate('100000000000001', '5511999990001', 'modelo_exemplo', 'pt_BR', ['Marina'])],
    'uploadMedia' => [fn (WhatsappCloudApi $api): mixed => $api->uploadMedia('100000000000001', 'bytes', 'image/jpeg', 'foto.jpg')],
    'sendMedia' => [fn (WhatsappCloudApi $api): mixed => $api->sendMedia('100000000000001', '5511999990001', MessageKind::Image, 'midia-1', 'Legenda', null)],
    'downloadMedia' => [fn (WhatsappCloudApi $api): mixed => $api->downloadMedia('midia-1')],
]);

beforeEach(function () {
    config(['services.whatsapp.graph_version' => 'v23.0']);
    fakeMetaForEveryOperation();
});

it('is the client the container gives for the interface', function () {
    expect(app(WhatsappCloudApi::class))->toBeInstanceOf(TenantWhatsappCloudApi::class);
});

it('sends every operation with the bearer token of the company', function (Closure $operation) {
    useWhatsappToken('tok-teste-123');

    $operation(app(WhatsappCloudApi::class));

    $headers = sentAuthorizationHeaders();

    expect($headers)->not->toBe([])
        ->and(array_unique($headers))->toBe(['Bearer tok-teste-123']);

    Http::assertSent(fn (Request $request): bool => ! str_contains($request->url(), 'graph.facebook.com') || str_contains($request->url(), 'graph.facebook.com/v23.0/'));
})->with('whatsapp operations');

it('says it is configured only while the company has a token', function () {
    $api = app(WhatsappCloudApi::class);

    expect($api->isConfigured())->toBeFalse();

    useWhatsappToken();

    expect($api->isConfigured())->toBeTrue();
});

it('sends nothing while the company has no token', function (Closure $operation) {
    $api = app(WhatsappCloudApi::class);

    try {
        $operation($api);
        $this->fail('Era para lançar');
    } catch (WhatsappSendFailed $e) {
        expect($e->transient)->toBeFalse()
            ->and($e->getMessage())->toBe('WhatsApp não configurado nesta empresa (Configurações → WhatsApp)');
    } catch (WhatsappMediaUnavailable $e) {
        expect($e->permanent)->toBeTrue()
            ->and($e->getMessage())->toBe('WhatsApp não configurado nesta empresa (Configurações → WhatsApp)');
    }

    Http::assertNothingSent();
})->with('whatsapp operations');

it('reads the token at every call: the same instance follows a token that changed', function () {
    $api = app(WhatsappCloudApi::class);

    useWhatsappToken('tok-teste-123');
    $api->sendText('100000000000001', '5511999990001', 'Primeira');

    useWhatsappToken('tok-teste-novo');
    $api->sendText('100000000000001', '5511999990001', 'Segunda');

    expect(sentAuthorizationHeaders())->toBe(['Bearer tok-teste-123', 'Bearer tok-teste-novo']);
});

it('keeps no token inside the client', function () {
    useWhatsappToken('tok-teste-123');

    $api = app(WhatsappCloudApi::class);
    $api->sendText('100000000000001', '5511999990001', 'Oi');

    expect(serialize((array) $api))->not->toContain('tok-teste-123')
        ->and((new ReflectionClass($api))->getProperties())->toBe([]);
});
