<?php

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Models\Tenant;
use App\Services\Whatsapp\WhatsappCloudApi;
use App\Support\TenantSettings;
use App\Support\TenantUrl;
use App\Support\WhatsappNumberRegistry;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\FakeWhatsappCloudApi;
use Tests\Support\TenantDisks;

/**
 * The verification query Meta sends, on the host of the given company.
 */
function webhookVerificationUrlOn(Tenant $tenant, string $verifyToken): string
{
    return tenantUrl($tenant, '/webhooks/whatsapp').'?'.http_build_query([
        'hub.mode' => 'subscribe',
        'hub.verify_token' => $verifyToken,
        'hub.challenge' => '1158201444',
    ]);
}

test('the verification code of a is not valid on b', function () {
    inTenant($this->a, fn () => TenantSettings::setWhatsappVerifyToken('codigo-de-a'));
    inTenant($this->b, fn () => TenantSettings::setWhatsappVerifyToken('codigo-de-b'));

    $refused = $this->get(webhookVerificationUrlOn($this->b, 'codigo-de-a'));
    $refused->assertForbidden();
    expect($refused->getContent())->toBe('');

    $accepted = $this->get(webhookVerificationUrlOn($this->a, 'codigo-de-a'));
    $accepted->assertOk();
    expect($accepted->getContent())->toBe('1158201444');
});

test('the webhook answers 404 on the central domain and on an unknown subdomain', function () {
    $query = '?'.http_build_query(['hub.mode' => 'subscribe', 'hub.verify_token' => 'qualquer', 'hub.challenge' => '1']);

    $this->get(centralUrl('/webhooks/whatsapp').$query)->assertNotFound();
    $this->get(tenantUrl(new Tenant(['id' => 'ninguem-mora-aqui']), '/webhooks/whatsapp').$query)->assertNotFound();

    expect(tenant())->toBeNull();
});

/**
 * A `value` of Meta with one text message of a lead.
 *
 * @return array<string, mixed>
 */
function isolatedMetaTextValue(string $wamid, string $body): array
{
    return [
        'messaging_product' => 'whatsapp',
        'metadata' => ['display_phone_number' => '5511999990001', 'phone_number_id' => '100000000000001'],
        'contacts' => [['profile' => ['name' => 'Mariana'], 'wa_id' => '5511999990000']],
        'messages' => [['from' => '5511999990000', 'id' => $wamid, 'timestamp' => '1760000000', 'type' => 'text', 'text' => ['body' => $body]]],
    ];
}

/**
 * Prepares a company to receive the webhook: its own application secret, the AI on and its stage.
 */
function arrangeWebhookCompany(Tenant $tenant, string $appSecret): void
{
    inTenant($tenant, function () use ($appSecret): void {
        useWhatsappAppSecret($appSecret);
        turnAiOn();
        Stage::factory()->handledByAi()->create(['name' => 'SDR']);
    });
}

/**
 * The contacts, the conversations and the messages that came from Meta (the ones with its id) in the company.
 *
 * @return array{contacts: int, conversations: int, messages: int}
 */
function webhookCountsIn(Tenant $tenant): array
{
    return inTenant($tenant, fn (): array => [
        'contacts' => Contact::query()->count(),
        'conversations' => Conversation::query()->count(),
        'messages' => Message::query()->whereNotNull('wamid')->count(),
    ]);
}

test('a webhook signed with the secret of a is refused on the host of b', function () {
    Queue::fake();
    arrangeWebhookCompany($this->a, 'seg-de-a');
    arrangeWebhookCompany($this->b, 'seg-de-b');
    $body = metaWebhookEnvelope(isolatedMetaTextValue('wamid.cruzada', 'Oi'));

    $response = signedMetaPost(tenantUrl($this->b, '/webhooks/whatsapp'), $body, 'seg-de-a');

    $response->assertUnauthorized();
    expect($response->getContent())->toBe('')
        ->and(webhookCountsIn($this->a))->toBe(['contacts' => 0, 'conversations' => 0, 'messages' => 0])
        ->and(webhookCountsIn($this->b))->toBe(['contacts' => 0, 'conversations' => 0, 'messages' => 0]);
    Queue::assertNothingPushed();
});

test('a message received in a does not show up in b', function () {
    Queue::fake();
    arrangeWebhookCompany($this->a, 'seg-de-a');
    arrangeWebhookCompany($this->b, 'seg-de-b');

    signedMetaPost(tenantUrl($this->a, '/webhooks/whatsapp'), metaWebhookEnvelope(isolatedMetaTextValue('wamid.de-a', 'Só de A')), 'seg-de-a')
        ->assertOk();

    expect(inTenant($this->a, fn (): ?string => Message::query()->where('wamid', 'wamid.de-a')->value('body')))->toBe('Só de A')
        ->and(webhookCountsIn($this->a))->toBe(['contacts' => 1, 'conversations' => 1, 'messages' => 1])
        ->and(webhookCountsIn($this->b))->toBe(['contacts' => 0, 'conversations' => 0, 'messages' => 0]);
});

test('a delivery status received in a does not change the message of b with the same Meta id', function () {
    arrangeWebhookCompany($this->a, 'seg-de-a');
    arrangeWebhookCompany($this->b, 'seg-de-b');
    $sent = fn (): int => Message::factory()->create(['type' => 'outbound', 'wamid' => 'wamid.mesmo-id', 'delivery_status' => 'sent'])->id;
    $idInA = inTenant($this->a, $sent);
    $idInB = inTenant($this->b, $sent);

    signedMetaPost(tenantUrl($this->a, '/webhooks/whatsapp'), metaWebhookEnvelope([
        'messaging_product' => 'whatsapp',
        'metadata' => ['display_phone_number' => '5511999990001', 'phone_number_id' => '100000000000001'],
        'statuses' => [['id' => 'wamid.mesmo-id', 'status' => 'read', 'timestamp' => '1794322800', 'recipient_id' => '5511999990000']],
    ]), 'seg-de-a')->assertOk();

    $statusOf = fn (int $id): Closure => fn (): ?string => Message::query()->findOrFail($id)->delivery_status?->value;

    expect(inTenant($this->a, $statusOf($idInA)))->toBe('read')
        ->and(inTenant($this->b, $statusOf($idInB)))->toBe('sent');
});

test('the AI trigger of a carries the address of a', function () {
    config([
        'services.n8n.simulation_webhook_url' => 'https://n8n.test/webhook/resposta',
        'services.n8n.platform_secret' => 'segredo-da-plataforma',
    ]);
    Http::fake(['n8n.test/*' => Http::response(['ok' => true])]);
    arrangeWebhookCompany($this->a, 'seg-de-a');
    arrangeWebhookCompany($this->b, 'seg-de-b');

    signedMetaPost(tenantUrl($this->a, '/webhooks/whatsapp'), metaWebhookEnvelope(isolatedMetaTextValue('wamid.ia-de-a', 'Oi')), 'seg-de-a')
        ->assertOk();

    $message = inTenant($this->a, fn (): Message => Message::query()->where('wamid', 'wamid.ia-de-a')->firstOrFail());
    $calls = Http::recorded()->map(fn (array $pair): Request => $pair[0])->values();

    expect($calls)->toHaveCount(1)
        ->and($calls[0]->data())->toBe([
            'conversation_id' => $message->conversation_id,
            'message_id' => $message->id,
            'company_url' => TenantUrl::base($this->a),
            'access_key' => $calls[0]['access_key'],
        ])
        ->and($calls[0]['access_key'])->toBeString()->not->toBeEmpty()
        ->and($calls->filter(fn (Request $call): bool => $call['company_url'] === TenantUrl::base($this->b)))->toHaveCount(0)
        ->and(webhookCountsIn($this->b)['messages'])->toBe(0);
});

test('a without an application secret answers 404 while b keeps receiving', function () {
    Queue::fake();
    arrangeWebhookCompany($this->b, 'seg-de-b');
    $body = metaWebhookEnvelope(isolatedMetaTextValue('wamid.de-b', 'Oi'));

    signedMetaPost(tenantUrl($this->a, '/webhooks/whatsapp'), $body, 'seg-de-b')->assertNotFound();
    signedMetaPost(tenantUrl($this->b, '/webhooks/whatsapp'), $body, 'seg-de-b')->assertOk();

    expect(webhookCountsIn($this->a)['messages'])->toBe(0)
        ->and(webhookCountsIn($this->b)['messages'])->toBe(1);
});

test('media received in a stays only under the files root of a', function () {
    TenantDisks::fake(Message::MEDIA_DISK);
    app()->instance(WhatsappCloudApi::class, FakeWhatsappCloudApi::returning('%PDF-1.4 arquivo de a', 'application/pdf'));
    arrangeWebhookCompany($this->a, 'seg-de-a');
    arrangeWebhookCompany($this->b, 'seg-de-b');

    signedMetaPost(tenantUrl($this->a, '/webhooks/whatsapp'), metaWebhookEnvelope([
        'messaging_product' => 'whatsapp',
        'metadata' => ['display_phone_number' => '5511999990001', 'phone_number_id' => '100000000000001'],
        'contacts' => [['profile' => ['name' => 'Mariana'], 'wa_id' => '5511999990000']],
        'messages' => [[
            'from' => '5511999990000', 'id' => 'wamid.documento-de-a', 'timestamp' => '1760000000', 'type' => 'document',
            'document' => ['id' => '1000000000000003', 'mime_type' => 'application/pdf', 'sha256' => 'abc', 'filename' => 'orcamento.pdf'],
        ]],
    ]), 'seg-de-a')->assertOk();

    $path = inTenant($this->a, fn (): ?string => Message::query()->where('wamid', 'wamid.documento-de-a')->value('media_path'));
    $rootOfA = (Str::slug((string) config('app.name')) ?: 'app').'/'.config('tenancy.filesystem.suffix_base').$this->a->getTenantKey();

    expect($path)->toBeString()
        ->and(inTenant($this->a, fn (): string => (string) Storage::disk(Message::MEDIA_DISK)->get((string) $path)))->toBe('%PDF-1.4 arquivo de a')
        ->and(inTenant($this->b, fn (): array => Storage::disk(Message::MEDIA_DISK)->allFiles()))->toBe([])
        ->and(TenantDisks::everything(Message::MEDIA_DISK))->toBe([$rootOfA.'/'.$path]);
});

test('a number that the central table gives to b records nothing on the host of a, even before a registers any number', function () {
    Queue::fake();
    arrangeWebhookCompany($this->a, 'mesmo-segredo');
    arrangeWebhookCompany($this->b, 'mesmo-segredo');
    inTenant($this->b, fn () => WhatsappNumberRegistry::claim('100000000000001'));

    signedMetaPost(tenantUrl($this->a, '/webhooks/whatsapp'), metaWebhookEnvelope(isolatedMetaTextValue('wamid.de-b-em-a', 'Oi')), 'mesmo-segredo')
        ->assertOk();

    expect(webhookCountsIn($this->a))->toBe(['contacts' => 0, 'conversations' => 0, 'messages' => 0]);
    Queue::assertNothingPushed();
});
