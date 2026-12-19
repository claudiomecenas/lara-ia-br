<?php

use App\Services\N8n\HttpN8nClient;
use App\Services\N8n\N8nClient;
use App\Services\N8n\N8nUnavailable;
use App\Services\N8n\UnconfiguredN8nClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeN8nClient;

beforeEach(function () {
    $this->client = new HttpN8nClient('https://n8n.test/webhook/simulacao', 'segredo-de-teste', 5);
});

it('binds the unconfigured client without a url and the http client with one', function () {
    config(['services.n8n.simulation_webhook_url' => '']);
    $unconfigured = app(N8nClient::class);
    expect($unconfigured)->toBeInstanceOf(UnconfiguredN8nClient::class)
        ->and($unconfigured->isConfigured())->toBeFalse()
        ->and(fn () => $unconfigured->triggerSimulation(1, 2))->toThrow(N8nUnavailable::class, 'Webhook do n8n não configurado');

    config(['services.n8n.simulation_webhook_url' => 'https://n8n.test/webhook/simulacao']);
    $http = app(N8nClient::class);
    expect($http)->toBeInstanceOf(HttpN8nClient::class)
        ->and($http->isConfigured())->toBeTrue();
});

it('posts the ids as json with the integration secret', function () {
    config(['services.n8n.secret' => 'segredo-configurado']);
    config(['services.n8n.simulation_webhook_url' => 'https://n8n.test/webhook/simulacao']);
    Http::fake(['n8n.test/*' => Http::response(['ok' => true])]);

    app(N8nClient::class)->triggerSimulation(12, 34);

    Http::assertSent(fn (Request $request) => $request->url() === 'https://n8n.test/webhook/simulacao'
        && $request->method() === 'POST'
        && $request->data() === ['conversation_id' => 12, 'message_id' => 34]
        && $request->hasHeader('X-Integration-Secret', 'segredo-configurado')
        && $request->hasHeader('Accept', 'application/json'));
});

it('throws unavailable on a non-2xx response', function () {
    Http::fake(['n8n.test/*' => Http::response('erro', 500)]);

    expect(fn () => $this->client->triggerSimulation(1, 2))->toThrow(N8nUnavailable::class, 'HTTP 500');
});

it('throws unavailable when the connection fails', function () {
    Http::fake(['n8n.test/*' => fn () => throw new ConnectionException('timeout')]);

    expect(fn () => $this->client->triggerSimulation(1, 2))->toThrow(N8nUnavailable::class, 'inacessível');
});

it('records calls and can fail in the fake', function () {
    $fake = new FakeN8nClient;
    $fake->triggerSimulation(1, 2);
    expect($fake->calls())->toBe([['conversation_id' => 1, 'message_id' => 2]]);

    expect(fn () => $fake->failing()->triggerSimulation(3, 4))->toThrow(N8nUnavailable::class);
    expect($fake->calls())->toHaveCount(2);
});

it('asks the Bela to answer a real conversation through the same webhook', function () {
    Http::fake(['n8n.test/*' => Http::response(['ok' => true])]);

    $this->client->triggerReply(56, 78);

    Http::assertSent(fn (Request $request) => $request->url() === 'https://n8n.test/webhook/simulacao'
        && $request->data() === ['conversation_id' => 56, 'message_id' => 78]
        && $request->hasHeader('X-Integration-Secret', 'segredo-de-teste'));
    expect(fn () => (new UnconfiguredN8nClient)->triggerReply(1, 2))->toThrow(N8nUnavailable::class);
});
