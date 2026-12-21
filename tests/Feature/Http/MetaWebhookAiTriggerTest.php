<?php

use App\Actions\Whatsapp\HandleMetaWebhook;
use App\Jobs\TriggerAiReply;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Models\WhatsappNumber;
use App\Services\N8n\N8nClient;
use App\Services\N8n\UnconfiguredN8nClient;
use Illuminate\Database\Connection;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FakeN8nClient;

beforeEach(function () {
    useWhatsappAppSecret('seg-teste-456');
    $this->n8n = new FakeN8nClient;
    app()->instance(N8nClient::class, $this->n8n);
    $this->sdr = Stage::factory()->handledByAi()->create(['name' => 'SDR', 'position' => 0]);
    $this->team = Stage::factory()->create(['name' => 'ATENDIMENTO', 'position' => 1]);
    $this->webhookUrl = route('webhooks.whatsapp', absolute: false);
    $this->post = fn (array ...$values) => signedMetaPost($this->webhookUrl, metaWebhookEnvelope(...$values), 'seg-teste-456');
});

/**
 * A `value` of Meta with text messages of one lead, received by the given company number.
 *
 * @param  list<string>  $wamids
 * @return array<string, mixed>
 */
function aiTriggerTextValue(array $wamids, string $from = '5511999990000', string $phoneNumberId = '100000000000001'): array
{
    return [
        'messaging_product' => 'whatsapp',
        'metadata' => ['display_phone_number' => '5511999990001', 'phone_number_id' => $phoneNumberId],
        'contacts' => [['profile' => ['name' => 'Mariana'], 'wa_id' => $from]],
        'messages' => array_map(fn (string $wamid): array => [
            'from' => $from, 'id' => $wamid, 'timestamp' => '1760000000', 'type' => 'text', 'text' => ['body' => 'Olá, quero um orçamento'],
        ], $wamids),
    ];
}

/**
 * The connection of the central database, where the queue keeps its jobs.
 */
function aiTriggerCentral(): Connection
{
    return DB::connection((string) config('tenancy.database.central_connection'));
}

/**
 * One worker runs what is available on the default queue and stops when nothing more is, without the pause a
 * worker takes when the queue is empty.
 */
function aiTriggerWork(): void
{
    Artisan::call('queue:work', ['--stop-when-empty' => true, '--queue' => 'default', '--sleep' => 0, '--memory' => 8192]);
}

/**
 * Every field of the conversation and every event it has, to compare before and after the trigger.
 *
 * @return array{fields: array<string, mixed>, events: list<string>}
 */
function aiTriggerConversationState(Conversation $conversation): array
{
    return [
        'fields' => (array) $conversation->fresh()?->getAttributes(),
        'events' => Message::query()->where('conversation_id', $conversation->id)->where('type', 'event')->orderBy('id')->pluck('body')->all(),
    ];
}

describe('dispatching', function () {
    beforeEach(fn () => Queue::fake());

    it('queues one trigger for a message of a conversation with the AI and calls nothing inside the request', function () {
        ($this->post)(aiTriggerTextValue(['wamid.ia1']))->assertOk();

        $message = Message::query()->where('wamid', 'wamid.ia1')->firstOrFail();

        Queue::assertPushed(TriggerAiReply::class, 1);
        Queue::assertPushedOn('default', TriggerAiReply::class, fn (TriggerAiReply $job): bool => $job->conversationId === $message->conversation_id && $job->messageId === $message->id);
        expect($this->n8n->calls())->toBe([]);
    });

    it('queues one trigger with the newest message when the batch brings three of the same conversation', function () {
        ($this->post)(aiTriggerTextValue(['wamid.ia1', 'wamid.ia2', 'wamid.ia3']))->assertOk();

        $third = Message::query()->where('wamid', 'wamid.ia3')->firstOrFail();

        Queue::assertPushed(TriggerAiReply::class, 1);
        Queue::assertPushed(TriggerAiReply::class, fn (TriggerAiReply $job): bool => $job->messageId === $third->id && $job->conversationId === $third->conversation_id);
    });

    it('queues one trigger per conversation with the AI', function () {
        ($this->post)(aiTriggerTextValue(['wamid.ia1']), aiTriggerTextValue(['wamid.ib1'], from: '5511988880000'))->assertOk();

        Queue::assertPushed(TriggerAiReply::class, 2);
        expect(Queue::pushed(TriggerAiReply::class)->map(fn (TriggerAiReply $job): int => $job->conversationId)->unique())->toHaveCount(2);
    });

    it('queues nothing more when Meta delivers the same batch again', function () {
        ($this->post)(aiTriggerTextValue(['wamid.ia1']))->assertOk();
        ($this->post)(aiTriggerTextValue(['wamid.ia1']))->assertOk();

        Queue::assertPushed(TriggerAiReply::class, 1);
    });

    it('queues nothing for what is not a new message of a conversation with the AI', function (Closure $arrange) {
        $value = $arrange->call($this);

        ($this->post)($value)->assertOk();

        Queue::assertNotPushed(TriggerAiReply::class);
        expect($this->n8n->calls())->toBe([]);
    })->with([
        'a conversation in a stage of the team' => [function (): array {
            $contact = Contact::factory()->create(['phone' => '+5511999990000']);
            Conversation::factory()->for($contact)->for($this->team)->create();

            return aiTriggerTextValue(['wamid.equipe1']);
        }],
        'a number the company did not register' => [function (): array {
            WhatsappNumber::factory()->default()->create(['phone_number_id' => '100000000000001']);

            return aiTriggerTextValue(['wamid.outro-numero'], phoneNumberId: '100000000000999');
        }],
        'a reaction' => [fn (): array => [
            'messaging_product' => 'whatsapp',
            'metadata' => ['display_phone_number' => '5511999990001', 'phone_number_id' => '100000000000001'],
            'contacts' => [['profile' => ['name' => 'Mariana'], 'wa_id' => '5511999990000']],
            'messages' => [[
                'from' => '5511999990000', 'id' => 'wamid.reacao', 'timestamp' => '1760000000', 'type' => 'reaction',
                'reaction' => ['message_id' => 'wamid.qualquer', 'emoji' => "\u{1F44D}"],
            ]],
        ]],
        'a batch of delivery statuses only' => [function (): array {
            Message::factory()->create(['type' => 'outbound', 'wamid' => 'wamid.equipe-status', 'delivery_status' => 'sent']);

            return [
                'messaging_product' => 'whatsapp',
                'metadata' => ['display_phone_number' => '5511999990001', 'phone_number_id' => '100000000000001'],
                'statuses' => [['id' => 'wamid.equipe-status', 'status' => 'delivered', 'timestamp' => '1794322800', 'recipient_id' => '5511999990000']],
            ];
        }],
    ]);

    it('reports the conversations asked for a reply with their newest message', function () {
        $outcome = app(HandleMetaWebhook::class)->handle(metaWebhookEnvelope(
            aiTriggerTextValue(['wamid.ia1', 'wamid.ia2']),
            aiTriggerTextValue(['wamid.ib1'], from: '5511988880000'),
        ));

        $newest = fn (string $wamid): Message => Message::query()->where('wamid', $wamid)->firstOrFail();

        expect($outcome->failed)->toBeFalse()
            ->and($outcome->triggeredConversations)->toBe([
                $newest('wamid.ia2')->conversation_id => $newest('wamid.ia2')->id,
                $newest('wamid.ib1')->conversation_id => $newest('wamid.ib1')->id,
            ]);
    });

    it('records the batch, answers 200 and queues nothing when the n8n is not configured', function () {
        app()->instance(N8nClient::class, new UnconfiguredN8nClient);

        ($this->post)(aiTriggerTextValue(['wamid.ia1']))->assertOk();

        expect(Message::query()->where('wamid', 'wamid.ia1')->exists())->toBeTrue();
        Queue::assertNotPushed(TriggerAiReply::class);
    });
});

describe('the worker', function () {
    beforeEach(function () {
        config(['queue.default' => 'database']);
        $this->logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $event): void {
            $this->logged[] = ['level' => $event->level, 'message' => $event->message, 'context' => $event->context];
        });
        $this->runTries = function (): void {
            aiTriggerWork();
            $this->travel(11)->seconds();
            aiTriggerWork();
            $this->travel(31)->seconds();
            aiTriggerWork();
            $this->travel(120)->seconds();
            aiTriggerWork();
        };
    });

    it('delivers the call accepted on the third try', function () {
        $this->n8n->failingTimes(2);

        ($this->post)(aiTriggerTextValue(['wamid.ia1']))->assertOk();
        ($this->runTries)();

        $message = Message::query()->where('wamid', 'wamid.ia1')->firstOrFail();

        expect($this->n8n->calls())->toBe(array_fill(0, 3, ['conversation_id' => $message->conversation_id, 'message_id' => $message->id]))
            ->and(aiTriggerCentral()->table('jobs')->count())->toBe(0)
            ->and(aiTriggerCentral()->table('failed_jobs')->count())->toBe(0)
            ->and(collect($this->logged)->where('message', TriggerAiReply::FAILURE_LOG))->toHaveCount(0);
    });

    it('gives up after the third try, keeps the message and logs the failure, leaving the conversation as it was', function () {
        $this->n8n->failing();

        ($this->post)(aiTriggerTextValue(['wamid.ia1']))->assertOk();

        $message = Message::query()->where('wamid', 'wamid.ia1')->firstOrFail();
        $conversation = Conversation::query()->findOrFail($message->conversation_id);
        $before = aiTriggerConversationState($conversation);

        ($this->runTries)();

        $failures = collect($this->logged)->where('message', TriggerAiReply::FAILURE_LOG)->values();

        expect($this->n8n->calls())->toHaveCount(3)
            ->and(aiTriggerCentral()->table('jobs')->count())->toBe(0)
            ->and(aiTriggerCentral()->table('failed_jobs')->count())->toBe(1)
            ->and(Message::query()->whereKey($message->id)->exists())->toBeTrue()
            ->and($failures)->toHaveCount(1)
            ->and($failures[0]['level'])->toBe('error')
            ->and($failures[0]['context']['conversation_id'])->toBe($conversation->id)
            ->and($failures[0]['context']['message_id'])->toBe($message->id)
            ->and(json_encode($failures[0]))->not->toContain('orçamento')
            ->and(aiTriggerConversationState($conversation))->toBe($before)
            ->and($conversation->fresh()?->ai_reply_requested_at)->toBeNull()
            ->and($conversation->fresh()?->ai_reply_failed_at)->toBeNull();
    });
});
