<?php

use App\Models\Tenant;
use App\Services\N8n\N8nClient;
use App\Services\N8n\UnconfiguredN8nClient;
use App\Support\TenantUrl;
use Illuminate\Http\Client\Request;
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

    $this->post(tenantUrl($this->a, '/_teste/n8n/11/12'))->assertNoContent();
    $this->post(tenantUrl($this->b, '/_teste/n8n/21/22'))->assertNoContent();

    [$inA, $inB] = n8nRequests();

    expect(n8nRequests())->toHaveCount(2)
        ->and($inA->url())->toBe(N8N_TEST_WEBHOOK)
        ->and($inB->url())->toBe(N8N_TEST_WEBHOOK)
        ->and($inA->header('X-Platform-Secret'))->toBe(['segredo-da-plataforma'])
        ->and($inB->header('X-Platform-Secret'))->toBe(['segredo-da-plataforma'])
        ->and($inA->data())->toBe(['conversation_id' => 11, 'message_id' => 12, 'company_url' => TenantUrl::base($this->a)])
        ->and($inB->data())->toBe(['conversation_id' => 21, 'message_id' => 22, 'company_url' => TenantUrl::base($this->b)])
        ->and($inA['company_url'])->not->toBe($inB['company_url'])
        ->and(parse_url($inA['company_url'], PHP_URL_HOST))->toBe($this->a->id.'.'.config('tenancy.product_domain'))
        ->and(parse_url($inB['company_url'], PHP_URL_HOST))->toBe($this->b->id.'.'.config('tenancy.product_domain'));
});

it('never sends the api secret of a company to the n8n, in a header or in the body', function () {
    foreach ([$this->a, $this->b] as $tenant) {
        inTenant($tenant, fn () => app(N8nClient::class)->triggerSimulation(1, 2));
    }

    expect(n8nRequests())->toHaveCount(2);

    foreach (n8nRequests() as $request) {
        expect($request->hasHeader('X-Integration-Secret'))->toBeFalse()
            ->and(json_encode($request->headers()))->not->toContain('segredo-da-api-de-uma-empresa')
            ->and($request->body())->not->toContain('segredo-da-api-de-uma-empresa')
            ->and(array_keys($request->data()))->toBe(['conversation_id', 'message_id', 'company_url']);
    }
});

it('sends the base of a when the call leaves outside of a request, with the scheme and the port of APP_URL', function () {
    config(['app.url' => 'https://qualquer.test:8443']);

    inTenant($this->a, fn () => app(N8nClient::class)->triggerReply(5, 6));

    $expected = 'https://'.$this->a->id.'.'.config('tenancy.product_domain').':8443';

    expect(n8nRequests())->toHaveCount(1)
        ->and(n8nRequests()[0]->data())->toBe(['conversation_id' => 5, 'message_id' => 6, 'company_url' => $expected])
        ->and(n8nRequests()[0]->header('X-Platform-Secret'))->toBe(['segredo-da-plataforma']);
});

it('reads the address at the time of the call, so a client resolved in a serves b with the base of b', function () {
    $client = inTenant($this->a, fn (): N8nClient => app(N8nClient::class));

    inTenant($this->b, fn () => $client->triggerReply(7, 8));

    expect(n8nRequests()[0]['company_url'])->toBe(TenantUrl::base($this->b));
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
