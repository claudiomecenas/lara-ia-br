<?php

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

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
function metaTextValue(array $messages, string $from = '5511999990000'): array
{
    return [
        'messaging_product' => 'whatsapp',
        'metadata' => ['display_phone_number' => '5511999990001', 'phone_number_id' => '100000000000001'],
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
