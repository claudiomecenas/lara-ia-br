<?php

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

/**
 * Opens a conversation with the AI in the company, with one message of the lead.
 */
function openKeyedConversation(Tenant $tenant, string $contactName): Conversation
{
    return inTenant($tenant, function () use ($contactName): Conversation {
        useIntegrationSecret('segredo-inventado');
        Stage::factory()->create(['name' => 'ATENDIMENTO', 'position' => 1]);

        $conversation = Conversation::factory()
            ->for(Contact::factory()->create(['name' => $contactName]))
            ->for(Stage::factory()->handledByAi()->create(['position' => 0]))
            ->create();

        Message::factory()->for($conversation)->create();

        return $conversation;
    });
}

function keyedCompanySnapshot(Tenant $tenant): string
{
    return inTenant($tenant, fn (): string => (string) json_encode(array_map(
        fn (string $table) => DB::table($table)->orderBy('id')->get(),
        ['contacts', 'conversations', 'messages', 'ai_access_keys'],
    )));
}

it('refuses the key of a on the host of b, even with a conversation of the same id there, and writes nothing', function () {
    Queue::fake();
    $inA = openKeyedConversation($this->a, 'Ana de A');
    $inB = openKeyedConversation($this->b, 'Bia de B');
    $key = inTenant($this->a, fn (): string => aiAccessKeyFor($inA));
    $headers = ['X-Ai-Access-Key' => $key];
    $path = "/api/integrations/conversations/{$inA->id}";
    $before = [keyedCompanySnapshot($this->a), keyedCompanySnapshot($this->b)];

    expect($inB->id)->toBe($inA->id);

    $calls = [
        ['GET', $path, []],
        ['POST', "{$path}/ai-messages", ['body' => 'Olá! Sou a IA.']],
        ['POST', "{$path}/handoff", ['summary' => 'Cliente quer orçamento']],
        ['POST', "{$path}/close", ['reason' => 'price', 'summary' => 'Achou caro']],
        ['POST', '/api/integrations/ai-fallback', ['feature' => 'ai', 'provider' => 'anthropic', 'reason' => 'HTTP 529', 'status' => 529, 'paused' => true, 'fallback_failed' => false]],
    ];

    foreach ($calls as [$method, $uri, $body]) {
        $this->json($method, tenantUrl($this->b, $uri), $body, $headers)
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Chave de acesso inválida.');
    }

    expect([keyedCompanySnapshot($this->a), keyedCompanySnapshot($this->b)])->toBe($before);

    $this->getJson(tenantUrl($this->a, $path), $headers)
        ->assertOk()
        ->assertJsonPath('conversation.contact.name', 'Ana de A');
});
