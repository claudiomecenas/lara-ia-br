<?php

use App\Models\Conversation;
use App\Models\Tenant;
use App\Services\N8n\N8nClient;
use App\Services\N8n\UnconfiguredN8nClient;
use App\Support\Ai\AiAccessKeys;
use App\Support\TenantUrl;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;

const N8N_TEST_WEBHOOK = 'https://n8n.test/webhook/simulacao';

/**
 * A route that asks the n8n for a reply inside a request, as the Simulator and the Chat do. It is registered
 * by the test only: the application has no such address.
 */
function registerN8nProbeRoute(): void
{
    Route::middleware('web')->post('/_teste/n8n/{conversation}/{message}', function (int $conversation, int $message) {
        app(N8nClient::class)->triggerReply($conversation, $message);

        return response()->noContent();
    });
}

/**
 * The requests sent to the n8n so far, in order.
 *
 * @return list<Request>
 */
function n8nRequests(): array
{
    return Http::recorded()->map(fn (array $pair): Request => $pair[0])->values()->all();
}

/**
 * The body of the call without the access key, which is random.
 *
 * @return array<string, mixed>
 */
function n8nBodyWithoutKey(Request $request): array
{
    return Arr::except($request->data(), 'access_key');
}

/**
 * Opens a conversation in the company and returns its id: the access key of a call belongs to one.
 */
function n8nConversationIn(Tenant $tenant): int
{
    return inTenant($tenant, fn (): int => Conversation::factory()->create()->id);
}

beforeEach(function () {
    config([
        'services.n8n.simulation_webhook_url' => N8N_TEST_WEBHOOK,
        'services.n8n.platform_secret' => 'segredo-da-plataforma',
    ]);

    foreach ([$this->a, $this->b] as $tenant) {
        inTenant($tenant, fn () => useIntegrationSecret('segredo-da-api-de-uma-empresa'));
    }

    Http::fake(['n8n.test/*' => Http::response(['ok' => true])]);
});

it('sends the same platform secret and the base of each company in requests on the hosts of a and of b', function () {
    registerN8nProbeRoute();
    $idInA = n8nConversationIn($this->a);
    n8nConversationIn($this->b);
    $idInB = n8nConversationIn($this->b);

    $this->post(tenantUrl($this->a, "/_teste/n8n/{$idInA}/12"))->assertNoContent();
    $this->post(tenantUrl($this->b, "/_teste/n8n/{$idInB}/22"))->assertNoContent();

    [$inA, $inB] = n8nRequests();

    expect(n8nRequests())->toHaveCount(2)
        ->and($inA->url())->toBe(N8N_TEST_WEBHOOK)
        ->and($inB->url())->toBe(N8N_TEST_WEBHOOK)
        ->and($inA->header('X-Platform-Secret'))->toBe(['segredo-da-plataforma'])
        ->and($inB->header('X-Platform-Secret'))->toBe(['segredo-da-plataforma'])
        ->and(n8nBodyWithoutKey($inA))->toBe(['conversation_id' => $idInA, 'message_id' => 12, 'company_url' => TenantUrl::base($this->a)])
        ->and(n8nBodyWithoutKey($inB))->toBe(['conversation_id' => $idInB, 'message_id' => 22, 'company_url' => TenantUrl::base($this->b)])
        ->and($inA['company_url'])->not->toBe($inB['company_url'])
        ->and(parse_url($inA['company_url'], PHP_URL_HOST))->toBe($this->a->id.'.'.config('tenancy.product_domain'))
        ->and(parse_url($inB['company_url'], PHP_URL_HOST))->toBe($this->b->id.'.'.config('tenancy.product_domain'));
});

it('sends in the body of a call of a an access key that resolves in a and not in b', function () {
    $id = n8nConversationIn($this->a);
    n8nConversationIn($this->b);

    inTenant($this->a, fn () => app(N8nClient::class)->triggerReply($id, 6));

    $key = n8nRequests()[0]['access_key'];

    expect(json_encode(n8nRequests()[0]->headers()))->not->toContain($key)
        ->and(inTenant($this->a, fn (): ?int => AiAccessKeys::resolve($key)?->conversation_id))->toBe($id)
        ->and(inTenant($this->b, fn (): ?int => AiAccessKeys::resolve($key)?->conversation_id))->toBeNull();
});

it('never sends the api secret of a company to the n8n, in a header or in the body', function () {
    foreach ([$this->a, $this->b] as $tenant) {
        $id = n8nConversationIn($tenant);
        inTenant($tenant, fn () => app(N8nClient::class)->triggerSimulation($id, 2));
    }

    expect(n8nRequests())->toHaveCount(2);

    foreach (n8nRequests() as $request) {
        expect($request->hasHeader('X-Integration-Secret'))->toBeFalse()
            ->and(json_encode($request->headers()))->not->toContain('segredo-da-api-de-uma-empresa')
            ->and($request->body())->not->toContain('segredo-da-api-de-uma-empresa')
            ->and(array_keys($request->data()))->toBe(['conversation_id', 'message_id', 'company_url', 'access_key']);
    }
});

it('sends the base of a when the call leaves outside of a request, with the scheme and the port of APP_URL', function () {
    config(['app.url' => 'https://qualquer.test:8443']);
    $id = n8nConversationIn($this->a);

    inTenant($this->a, fn () => app(N8nClient::class)->triggerReply($id, 6));

    $expected = 'https://'.$this->a->id.'.'.config('tenancy.product_domain').':8443';

    expect(n8nRequests())->toHaveCount(1)
        ->and(n8nBodyWithoutKey(n8nRequests()[0]))->toBe(['conversation_id' => $id, 'message_id' => 6, 'company_url' => $expected])
        ->and(n8nRequests()[0]->header('X-Platform-Secret'))->toBe(['segredo-da-plataforma']);
});

it('reads the address at the time of the call, so a client resolved in a serves b with the base of b', function () {
    $client = inTenant($this->a, fn (): N8nClient => app(N8nClient::class));

    $id = n8nConversationIn($this->b);

    inTenant($this->b, fn () => $client->triggerReply($id, 8));

    $key = n8nRequests()[0]['access_key'];

    expect(n8nRequests()[0]['company_url'])->toBe(TenantUrl::base($this->b))
        ->and(inTenant($this->b, fn (): ?int => AiAccessKeys::resolve($key)?->conversation_id))->toBe($id)
        ->and(inTenant($this->a, fn (): ?int => AiAccessKeys::resolve($key)?->conversation_id))->toBeNull();
});

it('sends nothing in either company while the platform secret is empty', function () {
    config(['services.n8n.platform_secret' => '']);

    foreach ([$this->a, $this->b] as $tenant) {
        $configured = inTenant($tenant, function (Tenant $tenant): bool {
            $client = app(N8nClient::class);

            expect($client)->toBeInstanceOf(UnconfiguredN8nClient::class);

            return $client->isConfigured();
        });

        expect($configured)->toBeFalse();
    }

    Http::assertNothingSent();
});
