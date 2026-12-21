<?php

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Services\N8n\N8nClient;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\FakeN8nClient;

beforeEach(function () {
    Stage::factory()->handledByAi()->create(['name' => 'SDR']);
    $this->webhookUrl = route('webhooks.whatsapp', absolute: false);
    $this->body = metaWebhookEnvelope([
        'messaging_product' => 'whatsapp',
        'metadata' => ['display_phone_number' => '5511999990001', 'phone_number_id' => '100000000000001'],
        'contacts' => [['profile' => ['name' => 'Mariana'], 'wa_id' => '5511999990000']],
        'messages' => [['from' => '5511999990000', 'id' => 'wamid.assinada', 'timestamp' => '1760000000', 'type' => 'text', 'text' => ['body' => 'Oi!']]],
    ]);
});

/**
 * Posts the raw body with the given `X-Hub-Signature-256` header as it is, or with no header when null.
 *
 * @return TestResponse<Response>
 */
function postMetaWebhookSignedAs(string $url, string $body, ?string $signatureHeader): TestResponse
{
    $server = ['CONTENT_TYPE' => 'application/json'];

    if ($signatureHeader !== null) {
        $server['HTTP_X_HUB_SIGNATURE_256'] = $signatureHeader;
    }

    return test()->call('POST', $url, [], [], [], $server, $body);
}

/**
 * @return array{contacts: int, conversations: int, messages: int}
 */
function businessCounts(): array
{
    return [
        'contacts' => Contact::query()->count(),
        'conversations' => Conversation::query()->count(),
        'messages' => Message::query()->count(),
    ];
}

it('accepts a body signed with the application secret of the company and records it', function () {
    useWhatsappAppSecret('seg-teste-456');

    $response = signedMetaPost($this->webhookUrl, $this->body, 'seg-teste-456');

    $response->assertOk();
    expect($response->getContent())->toBe('')
        ->and(Message::query()->where('wamid', 'wamid.assinada')->value('body'))->toBe('Oi!')
        ->and($response->headers->getCookies())->toBe([]);
});

it('refuses the same body with one more space under the original signature', function () {
    useWhatsappAppSecret('seg-teste-456');
    $signature = 'sha256='.hash_hmac('sha256', $this->body, 'seg-teste-456');

    $response = postMetaWebhookSignedAs($this->webhookUrl, $this->body.' ', $signature);

    $response->assertUnauthorized();
    expect($response->getContent())->toBe('')
        ->and(Message::query()->count())->toBe(0);
});

it('refuses an unproven body with 401, before anything is recorded or queued', function (Closure $signatureFor) {
    useWhatsappAppSecret('seg-teste-456');
    Queue::fake();
    Mail::fake();
    $n8n = new FakeN8nClient;
    app()->instance(N8nClient::class, $n8n);
    $before = businessCounts();

    $response = postMetaWebhookSignedAs($this->webhookUrl, $this->body, $signatureFor($this->body));

    $response->assertUnauthorized();
    expect($response->getContent())->toBe('')
        ->and(businessCounts())->toBe($before)
        ->and($n8n->calls())->toBe([]);
    Queue::assertNothingPushed();
    Mail::assertNothingQueued();
    Mail::assertNothingSent();
})->with([
    'missing' => fn (string $body): ?string => null,
    'empty' => fn (string $body): string => '',
    'without the prefix' => fn (string $body): string => hash_hmac('sha256', $body, 'seg-teste-456'),
    'another algorithm' => fn (string $body): string => 'sha1='.hash_hmac('sha1', $body, 'seg-teste-456'),
    'too short' => fn (string $body): string => 'sha256='.substr(hash_hmac('sha256', $body, 'seg-teste-456'), 0, 63),
    'not hexadecimal' => fn (string $body): string => 'sha256='.str_repeat('z', 64),
    'wrong' => fn (string $body): string => 'sha256='.str_repeat('a', 64),
    'signed with another secret' => fn (string $body): string => 'sha256='.hash_hmac('sha256', $body, 'segredo-de-outra-empresa'),
]);

it('answers 404 when the company has no application secret, with or without a signature', function () {
    signedMetaPost($this->webhookUrl, $this->body, 'seg-teste-456')->assertNotFound();
    postMetaWebhookSignedAs($this->webhookUrl, $this->body, null)->assertNotFound();

    expect(Message::query()->count())->toBe(0);
});

it('follows a replaced application secret on the next request', function () {
    useWhatsappAppSecret('seg-teste-456');
    signedMetaPost($this->webhookUrl, $this->body, 'seg-teste-456')->assertOk();

    useWhatsappAppSecret('seg-novo-789');

    signedMetaPost($this->webhookUrl, $this->body, 'seg-teste-456')->assertUnauthorized();
    signedMetaPost($this->webhookUrl, $this->body, 'seg-novo-789')->assertOk();
});
