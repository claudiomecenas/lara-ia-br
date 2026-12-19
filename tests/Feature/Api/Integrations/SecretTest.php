<?php

use App\Models\Conversation;

beforeEach(function () {
    config(['services.n8n.secret' => 'segredo-n8n']);
    $this->conversation = Conversation::factory()->create();
    $this->url = "/api/integrations/conversations/{$this->conversation->id}";
});

it('rejects requests without the secret header', function () {
    $this->getJson($this->url)
        ->assertUnauthorized()
        ->assertJsonPath('message', 'Segredo de integração inválido.');
});

it('rejects a wrong secret', function () {
    $this->getJson($this->url, integrationHeaders('errado'))->assertUnauthorized();
});

it('hides the routes when no secret is configured', function () {
    config(['services.n8n.secret' => '']);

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
