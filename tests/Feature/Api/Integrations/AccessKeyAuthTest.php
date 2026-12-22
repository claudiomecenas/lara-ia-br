<?php

use App\Models\AiAccessKey;
use App\Models\ClosingReason;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Support\TenantSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;

const INVALID_ACCESS_KEY = 'Chave de acesso inválida.';

beforeEach(function () {
    Queue::fake();
    Mail::fake();
    useIntegrationSecret();
    config(['services.n8n.closing_reasons' => ['price' => 'Preço']]);
    ClosingReason::factory()->create(['name' => 'Preço']);

    $stage = Stage::factory()->handledByAi()->create();
    Stage::factory()->create(['name' => 'ATENDIMENTO']);
    [$this->own, $this->other] = Conversation::factory()->count(2)->for($stage)->create()->all();
    $this->inbound = Message::factory()->for($this->own)->create();
    $this->key = aiAccessKeyFor($this->own);

    $this->callWithKey = fn (string $method, string $path, array $body = [], ?string $key = null): TestResponse => $this->json(
        $method,
        "/api/integrations/{$path}",
        $body,
        ['X-Ai-Access-Key' => $key ?? $this->key],
    );
});

/**
 * The four conversation routes, each with a body it accepts.
 *
 * @return array<string, array{0: string, 1: string, 2: array<string, mixed>}>
 */
function accessKeyConversationCalls(int $conversationId, int $messageId): array
{
    return [
        'show' => ['GET', "conversations/{$conversationId}", []],
        'ai-messages' => ['POST', "conversations/{$conversationId}/ai-messages", ['body' => 'Olá! Sou a IA.', 'message_id' => $messageId]],
        'handoff' => ['POST', "conversations/{$conversationId}/handoff", ['summary' => 'Cliente quer orçamento']],
        'close' => ['POST', "conversations/{$conversationId}/close", ['reason' => 'price', 'summary' => 'Achou caro']],
    ];
}

/**
 * Every row a refused call could have written, as it is.
 */
function accessKeySnapshot(): string
{
    return (string) json_encode([
        DB::table('conversations')->orderBy('id')->get(),
        DB::table('messages')->orderBy('id')->get(),
        DB::table('contacts')->orderBy('id')->get(),
    ]);
}

it('opens each route of its own conversation without the secret of the api', function () {
    foreach (accessKeyConversationCalls($this->own->id, $this->inbound->id) as $name => $call) {
        $response = ($this->callWithKey)(...$call);

        // The handoff takes the conversation from the AI, so the close after it is refused by the rule, not by the gate.
        expect($response->status())->toBe(['show' => 200, 'ai-messages' => 201, 'handoff' => 200, 'close' => 409][$name], $name)
            ->and($response->getContent())->not->toContain($this->key);
    }
});

it('closes its own conversation', function () {
    ($this->callWithKey)(...accessKeyConversationCalls($this->own->id, $this->inbound->id)['close'])->assertOk();

    expect($this->own->fresh()?->isOpen())->toBeFalse();
});

it('answers 401 on each route of another conversation of the company and writes nothing', function () {
    $before = accessKeySnapshot();

    foreach (accessKeyConversationCalls($this->other->id, $this->inbound->id) as $name => $call) {
        ($this->callWithKey)(...$call)->assertUnauthorized()->assertJsonPath('message', INVALID_ACCESS_KEY);

        expect(accessKeySnapshot())->toBe($before, "route {$name} wrote something");
    }
});

it('answers 401 for a conversation that does not exist, as for any other that is not its own', function () {
    ($this->callWithKey)('GET', 'conversations/999999')->assertUnauthorized()->assertJsonPath('message', INVALID_ACCESS_KEY);
    ($this->callWithKey)('GET', 'conversations/99999999999999999999999')->assertUnauthorized();
});

it('opens the ai-fallback route', function () {
    ($this->callWithKey)('POST', 'ai-fallback', [
        'feature' => 'ai', 'provider' => 'anthropic', 'reason' => 'HTTP 529 overloaded', 'status' => 529, 'paused' => true, 'fallback_failed' => false,
    ])->assertStatus(202);
});

it('does not open the inbound route', function () {
    $before = accessKeySnapshot();

    ($this->callWithKey)('POST', 'whatsapp/inbound', [
        'messaging_product' => 'whatsapp',
        'metadata' => ['display_phone_number' => '5511999990001', 'phone_number_id' => '100000000000001'],
        'contacts' => [['profile' => ['name' => 'Pessoa Inventada'], 'wa_id' => '5511988887777']],
        'messages' => [['from' => '5511988887777', 'id' => 'wamid.inventado', 'timestamp' => '1760000000', 'type' => 'text', 'text' => ['body' => 'Oi!']]],
    ])->assertUnauthorized();

    expect(accessKeySnapshot())->toBe($before);
});

it('answers 401 on every route it opened once the key is expired, and writes nothing', function () {
    $before = accessKeySnapshot();
    $this->travelTo(AiAccessKey::query()->sole()->expires_at->addSecond());

    foreach ([...accessKeyConversationCalls($this->own->id, $this->inbound->id), 'ai-fallback' => ['POST', 'ai-fallback', []]] as $call) {
        ($this->callWithKey)(...$call)->assertUnauthorized()->assertJsonPath('message', INVALID_ACCESS_KEY);
    }

    expect(accessKeySnapshot())->toBe($before);
});

it('answers 401 for an invented or empty key, even beside the right secret', function (string $key) {
    $this->getJson("/api/integrations/conversations/{$this->own->id}", ['X-Ai-Access-Key' => $key, ...integrationHeaders()])
        ->assertUnauthorized()
        ->assertJsonPath('message', INVALID_ACCESS_KEY);
})->with(['invented' => 'chave-inventada', 'empty' => '']);

it('works in a company without a secret of the api', function () {
    TenantSettings::setIntegrationSecret(null);

    ($this->callWithKey)('GET', "conversations/{$this->own->id}")->assertOk();
});

it('counts the calls with a key in the limit of 300 per minute', function () {
    $this->freezeSecond();
    $path = "conversations/{$this->own->id}";

    for ($call = 1; $call <= 300; $call++) {
        $status = ($this->callWithKey)('GET', $path)->status();

        if ($status !== 200) {
            $this->fail("Call {$call} answered {$status}.");
        }
    }

    ($this->callWithKey)('GET', $path)->assertTooManyRequests();
});

it('takes only the key on a route in the key mode and hands the resolved key to the request', function () {
    Route::middleware(['tenant', 'integration.access:key'])->get(
        '/_teste/chave/{conversation}',
        fn (Request $request) => response()->json(['key' => $request->attributes->get('ai_access_key')?->conversation_id]),
    );

    $this->getJson("/_teste/chave/{$this->own->id}", ['X-Ai-Access-Key' => $this->key])
        ->assertOk()
        ->assertExactJson(['key' => $this->own->id]);

    $this->getJson("/_teste/chave/{$this->own->id}", integrationHeaders())
        ->assertUnauthorized()
        ->assertJsonPath('message', INVALID_ACCESS_KEY);
});
