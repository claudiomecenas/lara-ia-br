<?php

use App\Models\Conversation;
use App\Support\TenantSettings;

beforeEach(function () {
    useIntegrationSecret();
    $this->conversation = Conversation::factory()->create();
    $this->url = "/api/integrations/conversations/{$this->conversation->id}";
});

/**
 * The six routes of the integrations API, for the given conversation.
 *
 * @return array<string, array{0: string, 1: string}>
 */
function integrationRoutes(int $conversationId): array
{
    return [
        'whatsapp/inbound' => ['POST', '/api/integrations/whatsapp/inbound'],
        'ai-fallback' => ['POST', '/api/integrations/ai-fallback'],
        'conversations show' => ['GET', "/api/integrations/conversations/{$conversationId}"],
        'conversations ai-messages' => ['POST', "/api/integrations/conversations/{$conversationId}/ai-messages"],
        'conversations handoff' => ['POST', "/api/integrations/conversations/{$conversationId}/handoff"],
        'conversations close' => ['POST', "/api/integrations/conversations/{$conversationId}/close"],
    ];
}

it('rejects requests without the secret header', function () {
    $this->getJson($this->url)
        ->assertUnauthorized()
        ->assertJsonPath('message', 'Segredo de integração inválido.');
});

it('rejects a wrong secret', function () {
    $this->getJson($this->url, integrationHeaders('errado'))->assertUnauthorized();
});

it('hides the routes when no secret is configured', function () {
    TenantSettings::setIntegrationSecret(null);

    $this->getJson($this->url, integrationHeaders())->assertNotFound()->assertJsonPath('message', 'Recurso não encontrado');
});

it('lets the right secret through with the integrations rate limit', function () {
    $this->getJson($this->url, integrationHeaders())
        ->assertOk()
        ->assertHeader('X-RateLimit-Limit', '300');
});

it('answers 404 in json for an unknown conversation', function () {
    $this->getJson('/api/integrations/conversations/999999', integrationHeaders())
        ->assertNotFound()
        ->assertJsonPath('message', 'Recurso não encontrado');
});

it('answers 404 on each of the six routes while the company has no secret', function () {
    TenantSettings::setIntegrationSecret(null);

    foreach (integrationRoutes($this->conversation->id) as [$method, $uri]) {
        foreach ([integrationHeaders(), integrationHeaders(''), ['Accept' => 'application/json']] as $headers) {
            $this->json($method, $uri, [], $headers)
                ->assertNotFound()
                ->assertExactJson(['message' => 'Recurso não encontrado']);
        }
    }
});

it('answers 401 on each of the six routes for a wrong or missing secret', function () {
    foreach (integrationRoutes($this->conversation->id) as [$method, $uri]) {
        foreach ([integrationHeaders('errado'), integrationHeaders(''), ['Accept' => 'application/json']] as $headers) {
            $this->json($method, $uri, [], $headers)
                ->assertUnauthorized()
                ->assertJsonPath('message', 'Segredo de integração inválido.');
        }
    }
});

it('lets the secret of the company through on each of the six routes', function () {
    foreach (integrationRoutes($this->conversation->id) as [$method, $uri]) {
        expect($this->json($method, $uri, [], integrationHeaders())->status())->not->toBeIn([401, 404]);
    }
});

it('stops accepting the old secret as soon as a new one is stored', function () {
    TenantSettings::setIntegrationSecret('segredo-novo');

    $this->getJson($this->url, integrationHeaders())->assertUnauthorized();
    $this->getJson($this->url, integrationHeaders('segredo-novo'))->assertOk();
});

it('ignores an environment variable or a configuration with another value', function () {
    $previous = getenv('N8N_INTEGRATION_SECRET');

    putenv('N8N_INTEGRATION_SECRET=segredo-do-ambiente');
    $_ENV['N8N_INTEGRATION_SECRET'] = $_SERVER['N8N_INTEGRATION_SECRET'] = 'segredo-do-ambiente';

    try {
        // The services configuration is read again with the variable set, as a boot with it in the .env would.
        config(['services' => require config_path('services.php')]);
        config(['services.n8n.secret' => 'segredo-do-ambiente']);

        expect(env('N8N_INTEGRATION_SECRET'))->toBe('segredo-do-ambiente');

        $this->getJson($this->url, integrationHeaders('segredo-do-ambiente'))->assertUnauthorized();
        $this->getJson($this->url, integrationHeaders())->assertOk();

        TenantSettings::setIntegrationSecret(null);

        $this->getJson($this->url, integrationHeaders('segredo-do-ambiente'))->assertNotFound();
    } finally {
        $previous === false ? putenv('N8N_INTEGRATION_SECRET') : putenv("N8N_INTEGRATION_SECRET={$previous}");
        unset($_ENV['N8N_INTEGRATION_SECRET'], $_SERVER['N8N_INTEGRATION_SECRET']);
    }
});

it('reads no integration secret from the configuration files or the environment', function () {
    expect(config('services.n8n'))->not->toHaveKey('secret');

    foreach (['config/services.php', '.env.example', 'phpunit.xml', 'app/Http/Middleware/EnsureIntegrationSecret.php'] as $file) {
        expect(file_get_contents(base_path($file)))->not->toContain('N8N_INTEGRATION'.'_SECRET');
    }
});
