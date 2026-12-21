<?php

use App\Actions\Atendimento\ReceiveWhatsappMessage;
use App\Actions\Atendimento\RecordWhatsappStatuses;
use App\Models\Message;
use App\Models\Stage;
use App\Support\InboundResult;
use App\Support\InboundWhatsappMessage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

/**
 * `ReceiveWhatsappMessage` that breaks, for an unexpected reason, on one Meta id and records the others as usual.
 * The text of the message goes into the exception, so the test can prove it never reaches the log.
 */
final class ReceiveWhatsappMessageFailingOnOneId extends ReceiveWhatsappMessage
{
    public string $failingWamid = '';

    public function handle(InboundWhatsappMessage $inbound, ?string $phoneNumberId = null): InboundResult
    {
        if ($inbound->wamid === $this->failingWamid) {
            throw new RuntimeException("Falha forçada no teste: {$inbound->body}");
        }

        return parent::handle($inbound, $phoneNumberId);
    }
}

/**
 * `RecordWhatsappStatuses` that breaks on the status of one Meta id and applies the others as usual.
 */
final class RecordWhatsappStatusesFailingOnOneId extends RecordWhatsappStatuses
{
    public string $failingWamid = '';

    /**
     * @param  array<int, mixed>  $statuses
     */
    public function handle(array $statuses): int
    {
        foreach ($statuses as $status) {
            if (is_array($status) && ($status['id'] ?? null) === $this->failingWamid) {
                throw new LogicException('Falha forçada no aviso de entrega');
            }
        }

        return parent::handle($statuses);
    }
}

beforeEach(function () {
    Queue::fake();
    useWhatsappAppSecret('seg-teste-456');
    Stage::factory()->handledByAi()->create(['name' => 'SDR']);
    $this->webhookUrl = route('webhooks.whatsapp', absolute: false);
});

/**
 * A batch of two text messages of one lead, the first one carrying a text that must never reach the log.
 */
function twoMessagesBatch(): string
{
    return metaWebhookEnvelope([
        'messaging_product' => 'whatsapp',
        'metadata' => ['display_phone_number' => '5511999990001', 'phone_number_id' => '100000000000001'],
        'contacts' => [['profile' => ['name' => 'Mariana'], 'wa_id' => '5511999990000']],
        'messages' => [
            ['from' => '5511999990000', 'id' => 'wamid.falha1', 'timestamp' => '1760000000', 'type' => 'text', 'text' => ['body' => 'Conteúdo sigiloso do cliente']],
            ['from' => '5511999990000', 'id' => 'wamid.segue2', 'timestamp' => '1760000001', 'type' => 'text', 'text' => ['body' => 'Segunda mensagem']],
        ],
    ]);
}

/**
 * @return array<string, int>
 */
function failureMessageCounts(): array
{
    return Message::query()->whereNotNull('wamid')->orderBy('wamid')->get()->countBy('wamid')->all();
}

it('records the rest of the batch, logs the failing item without its content and answers 500', function () {
    $failing = app(ReceiveWhatsappMessageFailingOnOneId::class);
    $failing->failingWamid = 'wamid.falha1';
    app()->instance(ReceiveWhatsappMessage::class, $failing);
    Log::spy();

    $response = signedMetaPost($this->webhookUrl, twoMessagesBatch(), 'seg-teste-456');

    $response->assertStatus(500);
    expect($response->getContent())->toBe('')
        ->and(failureMessageCounts())->toBe(['wamid.segue2' => 1]);

    $errors = [];
    Log::shouldHaveReceived('error')->once()->withArgs(function (string $message, array $context = []) use (&$errors): bool {
        $errors[] = $message.' '.json_encode($context, JSON_UNESCAPED_UNICODE);

        return true;
    });

    expect($errors[0])->toContain('wamid.falha1')
        ->toContain(RuntimeException::class)
        ->not->toContain('Conteúdo sigiloso do cliente')
        ->not->toContain('Falha forçada no teste');
});

it('answers 200 when the batch comes again without the failure, recording the first and keeping the second once', function () {
    $failing = app(ReceiveWhatsappMessageFailingOnOneId::class);
    $failing->failingWamid = 'wamid.falha1';
    app()->instance(ReceiveWhatsappMessage::class, $failing);
    signedMetaPost($this->webhookUrl, twoMessagesBatch(), 'seg-teste-456')->assertStatus(500);

    $failing->failingWamid = '';
    $response = signedMetaPost($this->webhookUrl, twoMessagesBatch(), 'seg-teste-456');

    $response->assertOk();
    expect($response->getContent())->toBe('')
        ->and(failureMessageCounts())->toBe(['wamid.falha1' => 1, 'wamid.segue2' => 1]);
});

it('applies the next delivery status when one of them fails, and answers 500', function () {
    $first = Message::factory()->create(['type' => 'outbound', 'wamid' => 'wamid.aviso1', 'delivery_status' => 'sent']);
    $second = Message::factory()->create(['type' => 'outbound', 'wamid' => 'wamid.aviso2', 'delivery_status' => 'sent']);
    $failing = app(RecordWhatsappStatusesFailingOnOneId::class);
    $failing->failingWamid = 'wamid.aviso1';
    app()->instance(RecordWhatsappStatuses::class, $failing);
    Log::spy();

    $response = signedMetaPost($this->webhookUrl, metaWebhookEnvelope([
        'messaging_product' => 'whatsapp',
        'metadata' => ['display_phone_number' => '5511999990001', 'phone_number_id' => '100000000000001'],
        'statuses' => [
            ['id' => 'wamid.aviso1', 'status' => 'delivered', 'timestamp' => '1794322800', 'recipient_id' => '5511999990000'],
            ['id' => 'wamid.aviso2', 'status' => 'delivered', 'timestamp' => '1794322800', 'recipient_id' => '5511999990000'],
        ],
    ]), 'seg-teste-456');

    $response->assertStatus(500);
    expect($response->getContent())->toBe('')
        ->and($first->fresh()?->delivery_status?->value)->toBe('sent')
        ->and($second->fresh()?->delivery_status?->value)->toBe('delivered');
    Log::shouldHaveReceived('error')->once()->withArgs(
        fn (string $message, array $context = []): bool => str_contains($message.json_encode($context), 'wamid.aviso1'),
    );
});
