<?php

use App\Enums\UserRole;
use App\Jobs\ProcessInboundMedia;
use App\Mail\RefusedWhatsappNumberMail;
use App\Models\Message;
use App\Models\Stage;
use App\Models\User;
use App\Models\WhatsappNumber;
use App\Support\InitialContent;
use Illuminate\Mail\SendQueuedMailable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    useWhatsappAppSecret('seg-teste-456');
    Stage::factory()->handledByAi()->create(['name' => 'SDR']);
    $this->webhookUrl = route('webhooks.whatsapp', absolute: false);
});

it('answers 200 to 301 signed posts from the same IP in the same minute', function () {
    $body = (string) json_encode(['object' => 'whatsapp_business_account', 'entry' => []]);
    $statuses = [];

    for ($request = 1; $request <= 301; $request++) {
        $statuses[] = signedMetaPost($this->webhookUrl, $body, 'seg-teste-456')->status();
    }

    expect(array_count_values($statuses))->toBe([200 => 301]);
});

it('keeps limiting the integrations routes at the 301st request', function () {
    useIntegrationSecret();

    for ($request = 1; $request <= 300; $request++) {
        $this->getJson('/api/integrations/conversations/999999', integrationHeaders())->assertNotFound();
    }

    $this->getJson('/api/integrations/conversations/999999', integrationHeaders())->assertTooManyRequests();
});

it('calls no external service before answering a batch with text, image and a refused number', function () {
    Queue::fake();
    Http::fake();
    app(InitialContent::class)->installPermissionsAndRoles();
    User::factory()->create()->assignRole(UserRole::Administrator->value);
    WhatsappNumber::factory()->default()->create(['phone_number_id' => '100000000000001']);
    $contacts = [['profile' => ['name' => 'Mariana'], 'wa_id' => '5511999990000']];

    $response = signedMetaPost($this->webhookUrl, metaWebhookEnvelope([
        'messaging_product' => 'whatsapp',
        'metadata' => ['display_phone_number' => '5511999990001', 'phone_number_id' => '100000000000001'],
        'contacts' => $contacts,
        'messages' => [
            ['from' => '5511999990000', 'id' => 'wamid.limite-texto', 'timestamp' => '1760000000', 'type' => 'text', 'text' => ['body' => 'Oi']],
            [
                'from' => '5511999990000', 'id' => 'wamid.limite-imagem', 'timestamp' => '1760000001', 'type' => 'image',
                'image' => ['id' => '1000000000000002', 'mime_type' => 'image/jpeg', 'sha256' => 'abc'],
            ],
        ],
    ], [
        'messaging_product' => 'whatsapp',
        'metadata' => ['display_phone_number' => '5511999990009', 'phone_number_id' => '100000000000009'],
        'contacts' => $contacts,
        'messages' => [['from' => '5511999990000', 'id' => 'wamid.limite-recusada', 'timestamp' => '1760000002', 'type' => 'text', 'text' => ['body' => 'Recusada']]],
    ]), 'seg-teste-456');

    $response->assertOk();
    Http::assertNothingSent();
    expect(Message::query()->whereNotNull('wamid')->orderBy('wamid')->pluck('wamid')->all())->toBe(['wamid.limite-imagem', 'wamid.limite-texto']);
    Queue::assertPushedOn(ProcessInboundMedia::QUEUE, ProcessInboundMedia::class);
    Queue::assertPushed(ProcessInboundMedia::class, 1);
    Queue::assertPushed(SendQueuedMailable::class, fn (SendQueuedMailable $job): bool => $job->mailable instanceof RefusedWhatsappNumberMail);
});
