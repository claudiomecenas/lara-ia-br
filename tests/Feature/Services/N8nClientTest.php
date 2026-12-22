<?php

use App\Models\Conversation;
use App\Services\N8n\HttpN8nClient;
use App\Services\N8n\N8nClient;
use App\Services\N8n\N8nUnavailable;
use App\Services\N8n\UnconfiguredN8nClient;
use App\Support\Ai\AiAccessKeys;
use App\Support\TenantUrl;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeN8nClient;

beforeEach(function () {
    $this->conversationId = Conversation::factory()->create()->id;
    $this->client = new HttpN8nClient('https://n8n.test/webhook/simulacao', 'segredo-de-teste', 5);
});

it('binds the unconfigured client without a url and the http client with one', function () {
    config(['services.n8n.platform_secret' => 'segredo-da-plataforma']);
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

it('is not configured and sends nothing with a url and an empty platform secret', function (mixed $emptySecret) {
    config(['services.n8n.simulation_webhook_url' => 'https://n8n.test/webhook/simulacao']);
    useIntegrationSecret('segredo-da-api');
    config(['services.n8n.platform_secret' => $emptySecret]);
    Http::fake();

    $client = app(N8nClient::class);

    expect($client)->toBeInstanceOf(UnconfiguredN8nClient::class)
        ->and($client->isConfigured())->toBeFalse()
        ->and(fn () => $client->triggerSimulation(1, 2))->toThrow(N8nUnavailable::class, 'Webhook do n8n não configurado')
        ->and(fn () => $client->triggerReply(1, 2))->toThrow(N8nUnavailable::class, 'Webhook do n8n não configurado');

    Http::assertNothingSent();
})->with(['empty string' => '', 'null' => null]);

it('posts the ids and the company address as json with the platform secret, never the api secret', function () {
    useIntegrationSecret('segredo-da-api');
    config(['services.n8n.platform_secret' => 'segredo-da-plataforma']);
    config(['services.n8n.simulation_webhook_url' => 'https://n8n.test/webhook/simulacao']);
    Http::fake(['n8n.test/*' => Http::response(['ok' => true])]);

    $client = app(N8nClient::class);
    $client->triggerSimulation($this->conversationId, 34);

    expect($client->isConfigured())->toBeTrue()
        ->and(TenantUrl::base())->toMatch('#^https?://[a-z0-9-]+(\.[a-z0-9-]+)*(:[0-9]{1,5})?$#');

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request) => $request->url() === 'https://n8n.test/webhook/simulacao'
        && $request->method() === 'POST'
        && Arr::except($request->data(), 'access_key') === ['conversation_id' => $this->conversationId, 'message_id' => 34, 'company_url' => TenantUrl::base()]
        && AiAccessKeys::resolve($request['access_key'])?->conversation_id === $this->conversationId
        && $request->hasHeader('X-Platform-Secret', 'segredo-da-plataforma')
        && ! $request->hasHeader('X-Integration-Secret')
        && ! str_contains($request->body().json_encode($request->headers()), 'segredo-da-api')
        && $request->hasHeader('Accept', 'application/json'));
});

it('throws unavailable on a non-2xx response', function () {
    Http::fake(['n8n.test/*' => Http::response('erro', 500)]);

    expect(fn () => $this->client->triggerSimulation($this->conversationId, 2))->toThrow(N8nUnavailable::class, 'HTTP 500');
});

it('throws unavailable when the connection fails', function () {
    Http::fake(['n8n.test/*' => fn () => throw new ConnectionException('timeout')]);

    expect(fn () => $this->client->triggerSimulation($this->conversationId, 2))->toThrow(N8nUnavailable::class, 'inacessível');
});

it('records calls and can fail in the fake', function () {
    $fake = new FakeN8nClient;
    $fake->triggerSimulation(1, 2);
    expect($fake->calls())->toBe([['conversation_id' => 1, 'message_id' => 2]]);

    expect(fn () => $fake->failing()->triggerSimulation(3, 4))->toThrow(N8nUnavailable::class);
    expect($fake->calls())->toHaveCount(2);
});

it('asks the AI to answer a real conversation through the same webhook', function () {
    Http::fake(['n8n.test/*' => Http::response(['ok' => true])]);

    $this->client->triggerReply($this->conversationId, 78);

    Http::assertSent(fn (Request $request) => $request->url() === 'https://n8n.test/webhook/simulacao'
        && Arr::except($request->data(), 'access_key') === ['conversation_id' => $this->conversationId, 'message_id' => 78, 'company_url' => TenantUrl::base()]
        && AiAccessKeys::resolve($request['access_key'])?->conversation_id === $this->conversationId
        && $request->hasHeader('X-Platform-Secret', 'segredo-de-teste'));
    expect(fn () => (new UnconfiguredN8nClient)->triggerReply(1, 2))->toThrow(N8nUnavailable::class);
});
