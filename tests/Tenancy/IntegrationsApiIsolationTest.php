<?php

use App\Models\ClosingReason;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Models\Tenant;
use App\Support\TenantSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * The secret of each company of the arrangement: different texts, so one can never pass for the other.
 */
function isolationSecret(Tenant $tenant): string
{
    return 'segredo-da-empresa-'.$tenant->id;
}

/**
 * Prepares a company to answer the API: its own secret, the stage of the AI, the stage of the team and the
 * closing reason the AI uses.
 */
function arrangeIntegrationCompany(Tenant $tenant): void
{
    inTenant($tenant, function () use ($tenant): void {
        useIntegrationSecret(isolationSecret($tenant));
        useAiConfiguration(['name' => 'Zeta']);

        Stage::factory()->handledByAi()->create(['name' => 'SDR', 'position' => 0]);
        Stage::factory()->create(['name' => 'ATENDIMENTO', 'position' => 1]);
        ClosingReason::factory()->create(['name' => 'Preço']);
    });
}

/**
 * Opens a conversation with the AI in the company, with one message of the lead, and returns its id.
 */
function openIsolatedConversation(Tenant $tenant, string $contactName, string $phone, string $body): int
{
    return inTenant($tenant, function () use ($contactName, $phone, $body): int {
        $conversation = Conversation::factory()
            ->for(Contact::factory()->create(['name' => $contactName, 'phone' => $phone]))
            ->for(Stage::query()->where('handled_by_ai', true)->firstOrFail())
            ->create();

        Message::factory()->for($conversation)->create(['body' => $body]);

        return $conversation->id;
    });
}

/**
 * The message of the lead in the conversation, the one a reply of the AI answers.
 */
function leadMessageIn(Tenant $tenant, int $conversationId): int
{
    return inTenant($tenant, fn (): int => Message::query()->where('conversation_id', $conversationId)->sole()->id);
}

/**
 * Everything the API could have written in the company: the rows of the business tables, as they are.
 *
 * @return array<string, list<array<string, mixed>>>
 */
function integrationSnapshot(Tenant $tenant): array
{
    return inTenant($tenant, function (): array {
        $rows = fn (string $table): array => DB::table($table)
            ->orderBy('id')
            ->get()
            ->map(fn (object $row): array => (array) $row)
            ->all();

        return [
            'contacts' => $rows('contacts'),
            'conversations' => $rows('conversations'),
            'messages' => $rows('messages'),
            'settings' => $rows('settings'),
        ];
    });
}

/**
 * @return array{contacts: int, conversations: int, messages: int}
 */
function integrationCounts(Tenant $tenant): array
{
    return inTenant($tenant, fn (): array => [
        'contacts' => DB::table('contacts')->count(),
        'conversations' => DB::table('conversations')->count(),
        'messages' => DB::table('messages')->count(),
    ]);
}

/**
 * The six routes of the API with a body each one accepts, for the given conversation: with the right secret,
 * every one of them would be attended. `$messageId` is the message of the lead the reply of the AI answers.
 *
 * @return array<string, array{0: string, 1: string, 2: array<string, mixed>}>
 */
function integrationCalls(int $conversationId, string $wamid = 'wamid.isolamento', int $messageId = 1): array
{
    $inbound = [
        'messaging_product' => 'whatsapp',
        'metadata' => ['display_phone_number' => '5511999990001', 'phone_number_id' => '100000000000001'],
        'contacts' => [['profile' => ['name' => 'Pessoa Nova'], 'wa_id' => '5511988887777']],
        'messages' => [['from' => '5511988887777', 'id' => $wamid, 'timestamp' => '1760000000', 'type' => 'text', 'text' => ['body' => 'Oi!']]],
    ];

    $fallback = ['feature' => 'ai', 'provider' => 'anthropic', 'reason' => 'HTTP 529 overloaded', 'status' => 529, 'paused' => true, 'fallback_failed' => false];

    return [
        'whatsapp/inbound' => ['POST', '/api/integrations/whatsapp/inbound', $inbound],
        'ai-fallback' => ['POST', '/api/integrations/ai-fallback', $fallback],
        'conversations show' => ['GET', "/api/integrations/conversations/{$conversationId}", []],
        'conversations ai-messages' => ['POST', "/api/integrations/conversations/{$conversationId}/ai-messages", ['body' => 'Olá! Sou a IA.', 'message_id' => $messageId]],
        'conversations handoff' => ['POST', "/api/integrations/conversations/{$conversationId}/handoff", ['summary' => 'Cliente quer orçamento']],
        'conversations close' => ['POST', "/api/integrations/conversations/{$conversationId}/close", ['reason' => 'price', 'summary' => 'Achou caro']],
    ];
}

/**
 * The four routes that take a conversation id.
 *
 * @return array<string, array{0: string, 1: string, 2: array<string, mixed>}>
 */
function integrationConversationCalls(int $conversationId): array
{
    return array_filter(
        integrationCalls($conversationId),
        fn (string $name): bool => str_starts_with($name, 'conversations '),
        ARRAY_FILTER_USE_KEY,
    );
}

/**
 * @param  array{0: string, 1: string, 2: array<string, mixed>}  $call
 * @return TestResponse<Response>
 */
function callIntegration(Tenant $host, array $call, string $secret): TestResponse
{
    [$method, $path, $body] = $call;

    return test()->json($method, tenantUrl($host, $path), $body, integrationHeaders($secret));
}

beforeEach(function () {
    Queue::fake();
    Mail::fake();
    Log::spy();

    config([
        'services.n8n.closing_reasons' => ['price' => 'Preço', 'disrespect' => 'Desrespeito', 'no_reply' => 'Sem resposta', 'other' => 'Outro'],
    ]);

    arrangeIntegrationCompany($this->a);
    arrangeIntegrationCompany($this->b);
});

it('records an inbound message only in the company of the host, called with its own secret', function () {
    $response = callIntegration($this->a, integrationCalls(1)['whatsapp/inbound'], isolationSecret($this->a))->assertOk();

    $response->assertJsonCount(1, 'results')
        ->assertJsonPath('results.0.wamid', 'wamid.isolamento')
        ->assertJsonPath('results.0.status', 'recorded')
        ->assertJsonPath('results.0.conversation.contact.name', 'Pessoa Nova');

    $inA = integrationCounts($this->a);

    // The lead message plus what opening a conversation records beside it.
    expect($inA['contacts'])->toBe(1)
        ->and($inA['conversations'])->toBe(1)
        ->and($inA['messages'])->toBeGreaterThanOrEqual(1)
        ->and(inTenant($this->a, fn (): int => Message::query()->whereNotNull('wamid')->count()))->toBe(1)
        ->and(integrationCounts($this->b))->toBe(['contacts' => 0, 'conversations' => 0, 'messages' => 0])
        ->and(inTenant($this->a, fn (): bool => Message::query()->where('wamid', 'wamid.isolamento')->exists()))->toBeTrue()
        ->and(inTenant($this->b, fn (): bool => Message::query()->where('wamid', 'wamid.isolamento')->exists()))->toBeFalse();
});

it('refuses the secret of a on the host of b on each of the six routes and writes nothing anywhere', function () {
    $id = openIsolatedConversation($this->a, 'Ana de A', '+5511911110001', 'Mensagem de A');

    expect(openIsolatedConversation($this->b, 'Bia de B', '+5511922220001', 'Mensagem de B'))->toBe($id);

    $before = ['a' => integrationSnapshot($this->a), 'b' => integrationSnapshot($this->b)];

    foreach (integrationCalls($id) as $name => $call) {
        callIntegration($this->b, $call, isolationSecret($this->a))
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Segredo de integração inválido.');

        callIntegration($this->a, $call, isolationSecret($this->b))
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Segredo de integração inválido.');

        expect(integrationSnapshot($this->a))->toBe($before['a'], "route {$name} wrote in a")
            ->and(integrationSnapshot($this->b))->toBe($before['b'], "route {$name} wrote in b");
    }

    Mail::assertNothingQueued();
    Mail::assertNothingSent();
    Queue::assertNothingPushed();
});

it('answers 404 with the body of today for a conversation id that only exists in the other company', function () {
    openIsolatedConversation($this->a, 'Ana de A', '+5511911110001', 'Mensagem de A');
    openIsolatedConversation($this->b, 'Bia de B', '+5511922220001', 'Mensagem de B');
    $onlyInA = openIsolatedConversation($this->a, 'Alice de A', '+5511911110002', 'Segunda de A');

    expect(inTenant($this->a, fn (): bool => Conversation::query()->whereKey($onlyInA)->exists()))->toBeTrue()
        ->and(inTenant($this->b, fn (): bool => Conversation::query()->whereKey($onlyInA)->exists()))->toBeFalse();

    $before = ['a' => integrationSnapshot($this->a), 'b' => integrationSnapshot($this->b)];
    $calls = integrationConversationCalls($onlyInA);

    expect($calls)->toHaveCount(4);

    foreach ($calls as $name => $call) {
        callIntegration($this->b, $call, isolationSecret($this->b))
            ->assertNotFound()
            ->assertExactJson(['message' => 'Recurso não encontrado']);

        expect(integrationSnapshot($this->a))->toBe($before['a'], "route {$name} wrote in a")
            ->and(integrationSnapshot($this->b))->toBe($before['b'], "route {$name} wrote in b");
    }

    callIntegration($this->a, $calls['conversations show'], isolationSecret($this->a))
        ->assertOk()
        ->assertJsonPath('conversation.id', $onlyInA)
        ->assertJsonPath('conversation.contact.name', 'Alice de A');
});

it('serves in b only the data of b for a conversation id that exists in both companies', function () {
    $first = openIsolatedConversation($this->a, 'Ana de A', '+5511911110001', 'Mensagem de A');
    $second = openIsolatedConversation($this->a, 'Alice de A', '+5511911110002', 'Segunda de A');

    expect(openIsolatedConversation($this->b, 'Bia de B', '+5511922220001', 'Mensagem de B'))->toBe($first)
        ->and(openIsolatedConversation($this->b, 'Bruna de B', '+5511922220002', 'Segunda de B'))->toBe($second);

    $before = integrationSnapshot($this->a);
    $secretOfB = isolationSecret($this->b);

    $shown = callIntegration($this->b, integrationCalls($first)['conversations show'], $secretOfB)->assertOk();

    $shown->assertJsonPath('conversation.id', $first)
        ->assertJsonPath('conversation.contact.name', 'Bia de B')
        ->assertJsonPath('conversation.contact.phone', '+5511922220001')
        ->assertJsonCount(1, 'history')
        ->assertJsonPath('history.0.body', 'Mensagem de B');

    expect($shown->getContent())->not->toContain('Ana de A')
        ->not->toContain('Mensagem de A')
        ->not->toContain('+5511911110001');

    callIntegration($this->b, integrationCalls($first, messageId: leadMessageIn($this->b, $first))['conversations ai-messages'], $secretOfB)
        ->assertCreated()
        ->assertJsonPath('message.body', 'Olá! Sou a IA.');

    callIntegration($this->b, integrationCalls($first)['conversations handoff'], $secretOfB)
        ->assertOk()
        ->assertJsonPath('conversation.id', $first)
        ->assertJsonPath('conversation.with_ai', false)
        ->assertJsonPath('conversation.stage', 'ATENDIMENTO');

    callIntegration($this->b, integrationCalls($second)['conversations close'], $secretOfB)
        ->assertOk()
        ->assertJsonPath('conversation.id', $second)
        ->assertJsonPath('conversation.closed', true)
        ->assertJsonPath('conversation.closing_reason', 'Preço');

    $state = fn (): array => [
        'first stage' => Conversation::query()->findOrFail($first)->stage?->name,
        'second open' => Conversation::query()->findOrFail($second)->isOpen(),
        'ai replies' => Message::query()->where('body', 'Olá! Sou a IA.')->count(),
    ];

    expect(inTenant($this->b, $state))->toBe(['first stage' => 'ATENDIMENTO', 'second open' => false, 'ai replies' => 1])
        ->and(inTenant($this->a, $state))->toBe(['first stage' => 'SDR', 'second open' => true, 'ai replies' => 0])
        ->and(integrationSnapshot($this->a))->toBe($before);
});

it('answers 404 on the six routes of a once its secret is removed, while b keeps answering', function () {
    $id = openIsolatedConversation($this->a, 'Ana de A', '+5511911110001', 'Mensagem de A');
    openIsolatedConversation($this->b, 'Bia de B', '+5511922220001', 'Mensagem de B');

    inTenant($this->a, fn () => TenantSettings::setIntegrationSecret(null));

    $before = integrationSnapshot($this->a);

    foreach (integrationCalls($id) as $name => $call) {
        foreach ([isolationSecret($this->a), isolationSecret($this->b), ''] as $secret) {
            callIntegration($this->a, $call, $secret)
                ->assertNotFound()
                ->assertExactJson(['message' => 'Recurso não encontrado']);
        }

        expect(integrationSnapshot($this->a))->toBe($before, "route {$name} wrote in a");
    }

    $calls = integrationCalls($id, messageId: leadMessageIn($this->b, $id));

    callIntegration($this->b, $calls['conversations show'], isolationSecret($this->b))
        ->assertOk()
        ->assertJsonPath('conversation.contact.name', 'Bia de B');
    callIntegration($this->b, $calls['whatsapp/inbound'], isolationSecret($this->b))
        ->assertOk()
        ->assertJsonPath('results.0.status', 'recorded');
    callIntegration($this->b, $calls['ai-fallback'], isolationSecret($this->b))->assertStatus(202);
    callIntegration($this->b, $calls['conversations ai-messages'], isolationSecret($this->b))->assertCreated();
    callIntegration($this->b, $calls['conversations handoff'], isolationSecret($this->b))->assertOk();
    callIntegration($this->b, $calls['conversations close'], isolationSecret($this->b))->assertStatus(409);

    expect(integrationSnapshot($this->a))->toBe($before)
        ->and(inTenant($this->b, fn (): bool => Message::query()->where('wamid', 'wamid.isolamento')->exists()))->toBeTrue();
});
