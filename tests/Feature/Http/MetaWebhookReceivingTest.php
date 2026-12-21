<?php

use App\Enums\UserRole;
use App\Jobs\ProcessInboundMedia;
use App\Mail\RefusedWhatsappNumberMail;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Models\User;
use App\Models\WhatsappNumber;
use App\Support\InitialContent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\Support\TestCache;

beforeEach(function () {
    Queue::fake();
    useWhatsappAppSecret('seg-teste-456');
    Stage::factory()->handledByAi()->create(['name' => 'SDR']);
    $this->webhookUrl = route('webhooks.whatsapp', absolute: false);
});

/**
 * A `value` of Meta with text messages of one lead, received by the given company number.
 *
 * @param  list<array{id: string, body: string}>  $messages
 * @return array<string, mixed>
 */
function metaTextValue(array $messages, string $from = '5511999990000', string $phoneNumberId = '100000000000001'): array
{
    return [
        'messaging_product' => 'whatsapp',
        'metadata' => ['display_phone_number' => '5511999990001', 'phone_number_id' => $phoneNumberId],
        'contacts' => [['profile' => ['name' => 'Mariana'], 'wa_id' => $from]],
        'messages' => array_map(fn (array $message): array => [
            'from' => $from, 'id' => $message['id'], 'timestamp' => '1760000000', 'type' => 'text', 'text' => ['body' => $message['body']],
        ], $messages),
    ];
}

/**
 * What the receiving wrote in the company, without ids and dates: the contacts, the conversations and the messages.
 *
 * @return array<string, mixed>
 */
function receivedSnapshot(): array
{
    return [
        'contacts' => Contact::query()->orderBy('phone')->get()->map(fn (Contact $contact): array => [$contact->name, $contact->phone])->all(),
        'conversations' => Conversation::query()->count(),
        'messages' => Message::query()->orderBy('wamid')->get()
            ->map(fn (Message $message): array => [$message->wamid, $message->type->value, $message->kind->value, $message->body, $message->meta])
            ->all(),
    ];
}

it('records the Meta fixture exactly as the integrations route does', function () {
    $value = json_decode((string) file_get_contents(base_path('tests/Fixtures/meta/inbound-mixed.json')), true);
    useIntegrationSecret();

    $connection = DB::connection('tenant');
    $connection->beginTransaction();
    $this->postJson('/api/integrations/whatsapp/inbound', $value, integrationHeaders())->assertOk();
    $byIntegrationsRoute = receivedSnapshot();
    $connection->rollBack();

    expect(Message::query()->count())->toBe(0);

    $response = signedMetaPost($this->webhookUrl, metaWebhookEnvelope($value), 'seg-teste-456');

    $response->assertOk();
    expect($response->getContent())->toBe('')
        ->and(array_filter(array_column($byIntegrationsRoute['messages'], 0)))->toHaveCount(6)
        ->and(receivedSnapshot())->toBe($byIntegrationsRoute);
});

it('moves a message the team sent forward with a delivered status', function () {
    $message = Message::factory()->create(['type' => 'outbound', 'wamid' => 'wamid.equipe1', 'delivery_status' => 'sent']);

    signedMetaPost($this->webhookUrl, metaWebhookEnvelope([
        'messaging_product' => 'whatsapp',
        'metadata' => ['display_phone_number' => '5511999990001', 'phone_number_id' => '100000000000001'],
        'statuses' => [['id' => 'wamid.equipe1', 'status' => 'delivered', 'timestamp' => '1794322800', 'recipient_id' => '5511999990000']],
    ]), 'seg-teste-456')->assertOk();

    expect($message->fresh()?->delivery_status?->value)->toBe('delivered');
});

it('records the messages of every entry, in the order they came', function () {
    signedMetaPost($this->webhookUrl, metaWebhookEnvelope(
        metaTextValue([['id' => 'wamid.entrada1', 'body' => 'Primeira']]),
        metaTextValue([['id' => 'wamid.entrada2', 'body' => 'Segunda']]),
    ), 'seg-teste-456')->assertOk();

    expect(Message::query()->whereNotNull('wamid')->orderBy('id')->pluck('wamid')->all())->toBe(['wamid.entrada1', 'wamid.entrada2'])
        ->and(Conversation::query()->count())->toBe(1);
});

it('records only the change of the messages field', function () {
    $body = (string) json_encode([
        'object' => 'whatsapp_business_account',
        'entry' => [[
            'id' => '200000000000001',
            'changes' => [
                ['field' => 'account_update', 'value' => metaTextValue([['id' => 'wamid.outro-campo', 'body' => 'Não grava']])],
                ['field' => 'messages', 'value' => metaTextValue([['id' => 'wamid.mensagens', 'body' => 'Grava']])],
            ],
        ]],
    ]);

    signedMetaPost($this->webhookUrl, $body, 'seg-teste-456')->assertOk();

    expect(Message::query()->whereNotNull('wamid')->pluck('wamid')->all())->toBe(['wamid.mensagens']);
});

/**
 * How many messages came from Meta (the ones with its id), by that id.
 *
 * @return array<string, int>
 */
function metaMessageCounts(): array
{
    return Message::query()->whereNotNull('wamid')->orderBy('wamid')->get()->countBy('wamid')->all();
}

it('keeps one message per Meta id when the same batch arrives twice', function () {
    $body = metaWebhookEnvelope(metaTextValue([
        ['id' => 'wamid.repetida1', 'body' => 'Primeira'],
        ['id' => 'wamid.repetida2', 'body' => 'Segunda'],
    ]));

    signedMetaPost($this->webhookUrl, $body, 'seg-teste-456')->assertOk();
    signedMetaPost($this->webhookUrl, $body, 'seg-teste-456')->assertOk();

    expect(metaMessageCounts())->toBe(['wamid.repetida1' => 1, 'wamid.repetida2' => 1])
        ->and(Conversation::query()->count())->toBe(1);
});

it('refuses a batch of an unknown number in a company with a number, logging it and queuing one e-mail', function () {
    Mail::fake();
    Log::spy();
    TestCache::flush();
    app(InitialContent::class)->installPermissionsAndRoles();
    User::factory()->create()->assignRole(UserRole::Administrator->value);
    WhatsappNumber::factory()->default()->create(['phone_number_id' => '100000000000001']);

    $response = signedMetaPost($this->webhookUrl, metaWebhookEnvelope(
        metaTextValue([['id' => 'wamid.recusada', 'body' => 'Oi']], phoneNumberId: '100000000000009'),
    ), 'seg-teste-456');

    $response->assertOk();
    expect($response->getContent())->toBe('')
        ->and(Contact::query()->count())->toBe(0)
        ->and(Conversation::query()->count())->toBe(0)
        ->and(Message::query()->count())->toBe(0);
    Log::shouldHaveReceived('warning')->once()
        ->with('Mensagem do WhatsApp recusada: número não cadastrado ou inativo', ['phone_number_id' => '100000000000009']);
    Mail::assertQueued(RefusedWhatsappNumberMail::class, 1);
});

it('queues one media download for an image message', function () {
    signedMetaPost($this->webhookUrl, metaWebhookEnvelope([
        'messaging_product' => 'whatsapp',
        'metadata' => ['display_phone_number' => '5511999990001', 'phone_number_id' => '100000000000001'],
        'contacts' => [['profile' => ['name' => 'Mariana'], 'wa_id' => '5511999990000']],
        'messages' => [[
            'from' => '5511999990000', 'id' => 'wamid.imagem', 'timestamp' => '1760000000', 'type' => 'image',
            'image' => ['id' => '1000000000000002', 'mime_type' => 'image/jpeg', 'sha256' => 'abc', 'caption' => 'Minhas malas'],
        ]],
    ]), 'seg-teste-456')->assertOk();

    $message = Message::query()->where('wamid', 'wamid.imagem')->firstOrFail();

    Queue::assertPushed(ProcessInboundMedia::class, 1);
    Queue::assertPushed(ProcessInboundMedia::class, fn (ProcessInboundMedia $job): bool => $job->messageId === $message->id);
});

it('records nothing for a reaction and still answers 200', function () {
    signedMetaPost($this->webhookUrl, metaWebhookEnvelope([
        'messaging_product' => 'whatsapp',
        'metadata' => ['display_phone_number' => '5511999990001', 'phone_number_id' => '100000000000001'],
        'contacts' => [['profile' => ['name' => 'Mariana'], 'wa_id' => '5511999990000']],
        'messages' => [[
            'from' => '5511999990000', 'id' => 'wamid.reacao', 'timestamp' => '1760000000', 'type' => 'reaction',
            'reaction' => ['message_id' => 'wamid.qualquer', 'emoji' => "\u{1F44D}"],
        ]],
    ]), 'seg-teste-456')->assertOk();

    expect(Contact::query()->count())->toBe(0)
        ->and(Conversation::query()->count())->toBe(0)
        ->and(Message::query()->count())->toBe(0);
});

it('answers 200 to a batch with a valid, a refused and a duplicated message, recording only the valid one', function () {
    Mail::fake();
    TestCache::flush();
    WhatsappNumber::factory()->default()->create(['phone_number_id' => '100000000000001']);
    signedMetaPost($this->webhookUrl, metaWebhookEnvelope(metaTextValue([['id' => 'wamid.ja-gravada', 'body' => 'Antes']])), 'seg-teste-456')
        ->assertOk();
    $conversations = Conversation::query()->count();

    $response = signedMetaPost($this->webhookUrl, metaWebhookEnvelope(
        metaTextValue([['id' => 'wamid.valida', 'body' => 'Nova']]),
        metaTextValue([['id' => 'wamid.de-outro-numero', 'body' => 'Recusada']], '5511988880000', '100000000000009'),
        metaTextValue([['id' => 'wamid.ja-gravada', 'body' => 'Antes']]),
    ), 'seg-teste-456');

    $response->assertOk();
    expect($response->getContent())->toBe('')
        ->and(metaMessageCounts())->toBe(['wamid.ja-gravada' => 1, 'wamid.valida' => 1])
        ->and(Contact::query()->count())->toBe(1)
        ->and(Conversation::query()->count())->toBe($conversations);
});

it('answers 200 and records nothing for a body that is not a WhatsApp event', function (string $body) {
    $response = signedMetaPost($this->webhookUrl, $body, 'seg-teste-456');

    $response->assertOk();
    expect($response->getContent())->toBe('')
        ->and(Contact::query()->count())->toBe(0)
        ->and(Conversation::query()->count())->toBe(0)
        ->and(Message::query()->count())->toBe(0);
    Queue::assertNothingPushed();
})->with([
    'not JSON' => ['nao-e-json'],
    'empty body' => [''],
    'JSON that is not an object' => ['"texto"'],
    'JSON list' => ['[1, 2, 3]'],
    'event of another Meta product' => [(string) json_encode([
        'object' => 'instagram',
        'entry' => [['id' => '200000000000001', 'changes' => [['field' => 'messages', 'value' => metaTextValue([['id' => 'wamid.instagram', 'body' => 'Oi']])]]]],
    ])],
    'envelope without entry' => [(string) json_encode(['object' => 'whatsapp_business_account'])],
    'entry that is not a list of objects' => [(string) json_encode(['object' => 'whatsapp_business_account', 'entry' => 'nada'])],
]);
