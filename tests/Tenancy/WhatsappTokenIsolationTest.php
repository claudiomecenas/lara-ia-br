<?php

use App\Actions\Atendimento\SendAgentMessage;
use App\Enums\DeliveryStatus;
use App\Enums\MessageKind;
use App\Jobs\DeliverWhatsappMessage;
use App\Jobs\ProcessInboundMedia;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WhatsappNumber;
use App\Services\Speech\SpeechToText;
use App\Services\Whatsapp\WhatsappCloudApi;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeSpeechToText;
use Tests\Support\TenantDisks;

/*
 | Point 6 of the isolation of the WhatsApp phase: the token is of each company. Meta is always a fake
 | (`Http::fake`); what is checked is the `Authorization` header of what would leave, in the order it left.
 */

/**
 * Answers of Meta that serve the five operations.
 */
function fakeMetaForBothCompanies(): void
{
    $sequence = 0;

    Http::fake([
        // The id of the message is new at every answer: a company never gets the same id twice.
        'graph.facebook.com/*' => function () use (&$sequence) {
            $sequence++;

            return Http::response([
                'messages' => [['id' => "wamid.teste.{$sequence}"]],
                'id' => 'midia-1',
                'url' => 'https://lookaside.test/arquivo-1',
                'mime_type' => 'audio/ogg',
                'file_size' => 5,
            ]);
        },
        'lookaside.test/*' => Http::response('OGG12', 200, ['Content-Type' => 'audio/ogg']),
    ]);
}

/**
 * The tokens that left, one per request, in order, without the `Bearer ` in front.
 *
 * @return list<string>
 */
function tokensSentToMeta(): array
{
    return Http::recorded()
        ->map(fn (array $pair): string => str_replace('Bearer ', '', (string) ($pair[0]->header('Authorization')[0] ?? '')))
        ->values()
        ->all();
}

/**
 * A message of the team written by the sending Action in the company: with a token it is queued for delivery.
 */
function sendAsTeamIn(Tenant $tenant, string $body = 'Olá, tudo bem?'): int
{
    return inTenant($tenant, function () use ($body): int {
        $number = WhatsappNumber::query()->first() ?? WhatsappNumber::factory()->default()->create();
        $user = User::factory()->create();
        $conversation = Conversation::factory()->assignedTo($user)->withWindowOpen($number)->create();

        return app(SendAgentMessage::class)->handle($conversation, $user, $body)->id;
    });
}

/**
 * The company of each job waiting in the central table, oldest first.
 *
 * @return list<array{queue: string, tenant: string|null, name: string}>
 */
function waitingWhatsappJobs(): array
{
    return DB::connection((string) config('tenancy.database.central_connection'))->table('jobs')->orderBy('id')->get()
        ->map(function (object $row): array {
            $payload = json_decode((string) $row->payload, true);

            return [
                'queue' => (string) $row->queue,
                'tenant' => $payload['tenant_id'] ?? null,
                'name' => (string) $payload['displayName'],
            ];
        })
        ->all();
}

/**
 * One worker, started outside of any company, runs every waiting job and stops. No job may fail.
 */
function workTheWhatsappQueue(): void
{
    expect(tenant())->toBeNull();

    Artisan::call('queue:work', ['--stop-when-empty' => true, '--queue' => 'whatsapp,media,default', '--memory' => 8192]);

    $central = DB::connection((string) config('tenancy.database.central_connection'));

    expect($central->table('failed_jobs')->pluck('exception')->all())->toBe([])
        ->and($central->table('jobs')->count())->toBe(0);
}

function deliveryStatusIn(Tenant $tenant, int $messageId): ?DeliveryStatus
{
    return inTenant($tenant, fn (): ?DeliveryStatus => Message::query()->findOrFail($messageId)->delivery_status);
}

dataset('whatsapp operations of a company', [
    'sendText' => [fn (WhatsappCloudApi $api): mixed => $api->sendText('100000000000001', '5511999990001', 'Oi')],
    'sendTemplate' => [fn (WhatsappCloudApi $api): mixed => $api->sendTemplate('100000000000001', '5511999990001', 'modelo_exemplo', 'pt_BR', ['Marina'])],
    'uploadMedia' => [fn (WhatsappCloudApi $api): mixed => $api->uploadMedia('100000000000001', 'bytes', 'image/jpeg', 'foto.jpg')],
    'sendMedia' => [fn (WhatsappCloudApi $api): mixed => $api->sendMedia('100000000000001', '5511999990001', MessageKind::Image, 'midia-1', 'Legenda', null)],
    'downloadMedia' => [fn (WhatsappCloudApi $api): mixed => $api->downloadMedia('midia-1')],
]);

describe('each company sends with its own token, also in a queued job', function () {
    beforeEach(function () {
        config(['queue.default' => 'database']);

        fakeMetaForBothCompanies();
    });

    test('every operation made inside a company carries the token of that company and never the one of the other', function (Closure $operation) {
        inTenant($this->a, fn () => useWhatsappToken('tok-de-a'));
        inTenant($this->b, fn () => useWhatsappToken('tok-de-b'));

        // One instance for the three calls, as a worker that keeps what it resolved.
        $api = app(WhatsappCloudApi::class);

        inTenant($this->a, fn () => $operation($api));
        $afterA = tokensSentToMeta();

        inTenant($this->b, fn () => $operation($api));
        $afterB = array_slice(tokensSentToMeta(), count($afterA));

        inTenant($this->a, fn () => $operation($api));
        $again = array_slice(tokensSentToMeta(), count($afterA) + count($afterB));

        expect($afterA)->not->toBe([])
            ->and(array_unique($afterA))->toBe(['tok-de-a'])
            ->and(array_values(array_unique($afterB)))->toBe(['tok-de-b'])
            ->and(array_values(array_unique($again)))->toBe(['tok-de-a'])
            ->and($api->isConfigured())->toBeFalse()
            ->and(inTenant($this->a, fn (): bool => $api->isConfigured()))->toBeTrue();
    })->with('whatsapp operations of a company');

    test('one worker delivers a message of one company and then one of the other, each with its own token', function () {
        inTenant($this->a, fn () => useWhatsappToken('tok-de-a'));
        inTenant($this->b, fn () => useWhatsappToken('tok-de-b'));

        $first = sendAsTeamIn($this->a);
        $second = sendAsTeamIn($this->b);
        $third = sendAsTeamIn($this->a);

        expect(waitingWhatsappJobs())->toBe([
            ['queue' => DeliverWhatsappMessage::QUEUE, 'tenant' => 'a', 'name' => DeliverWhatsappMessage::class],
            ['queue' => DeliverWhatsappMessage::QUEUE, 'tenant' => 'b', 'name' => DeliverWhatsappMessage::class],
            ['queue' => DeliverWhatsappMessage::QUEUE, 'tenant' => 'a', 'name' => DeliverWhatsappMessage::class],
        ])->and(tokensSentToMeta())->toBe([]);

        workTheWhatsappQueue();

        expect(tokensSentToMeta())->toBe(['tok-de-a', 'tok-de-b', 'tok-de-a'])
            ->and(deliveryStatusIn($this->a, $first))->toBe(DeliveryStatus::Sent)
            ->and(deliveryStatusIn($this->b, $second))->toBe(DeliveryStatus::Sent)
            ->and(deliveryStatusIn($this->a, $third))->toBe(DeliveryStatus::Sent)
            ->and(tenant())->toBeNull();
    });

    test('one worker downloads the media of one company and then of the other, each with its own token', function () {
        TenantDisks::fake(Message::MEDIA_DISK);
        app()->instance(SpeechToText::class, FakeSpeechToText::returning('Quero um orçamento.'));

        inTenant($this->a, fn () => useWhatsappToken('tok-de-a'));
        inTenant($this->b, fn () => useWhatsappToken('tok-de-b'));

        $queue = function (): int {
            $message = Message::factory()->for(Conversation::factory())->audio('midia-1')->create();

            ProcessInboundMedia::dispatch($message->id);

            return $message->id;
        };

        $ofA = inTenant($this->a, $queue);
        $ofB = inTenant($this->b, $queue);

        expect(array_column(waitingWhatsappJobs(), 'tenant'))->toBe(['a', 'b'])
            ->and(array_column(waitingWhatsappJobs(), 'queue'))->toBe([ProcessInboundMedia::QUEUE, ProcessInboundMedia::QUEUE]);

        workTheWhatsappQueue();

        // Each download is two requests: the address of the file and the file itself.
        expect(tokensSentToMeta())->toBe(['tok-de-a', 'tok-de-a', 'tok-de-b', 'tok-de-b'])
            ->and(inTenant($this->a, fn (): ?string => Message::query()->findOrFail($ofA)->media_path))->not->toBeNull()
            ->and(inTenant($this->b, fn (): ?string => Message::query()->findOrFail($ofB)->media_path))->not->toBeNull();
    });

    test('a job queued before the token was replaced leaves with the new token', function () {
        inTenant($this->a, fn () => useWhatsappToken('tok-de-a'));
        inTenant($this->b, fn () => useWhatsappToken('tok-de-b'));

        $messageId = sendAsTeamIn($this->a);

        inTenant($this->a, fn () => useWhatsappToken('tok-novo-de-a'));

        workTheWhatsappQueue();

        expect(tokensSentToMeta())->toBe(['tok-novo-de-a'])
            ->and(deliveryStatusIn($this->a, $messageId))->toBe(DeliveryStatus::Sent);
    });

    test('the company without a token queues nothing and the one with a token does', function () {
        inTenant($this->b, fn () => useWhatsappToken('tok-de-b'));

        $ofA = sendAsTeamIn($this->a);
        $ofB = sendAsTeamIn($this->b);

        expect(deliveryStatusIn($this->a, $ofA))->toBeNull()
            ->and(deliveryStatusIn($this->b, $ofB))->toBe(DeliveryStatus::Pending)
            ->and(waitingWhatsappJobs())->toBe([['queue' => DeliverWhatsappMessage::QUEUE, 'tenant' => 'b', 'name' => DeliverWhatsappMessage::class]]);

        workTheWhatsappQueue();

        expect(tokensSentToMeta())->toBe(['tok-de-b'])
            ->and(deliveryStatusIn($this->a, $ofA))->toBeNull()
            ->and(deliveryStatusIn($this->b, $ofB))->toBe(DeliveryStatus::Sent);
    });

    test('the queues, the tries and the waits of the two jobs are the ones of before', function (string $job, string $queue) {
        $instance = new $job(1);

        expect($instance->tries)->toBe(3)
            ->and($instance->backoff)->toBe([10, 60])
            ->and($instance->queue)->toBe($queue);
    })->with([
        'delivery' => [DeliverWhatsappMessage::class, 'whatsapp'],
        'media' => [ProcessInboundMedia::class, 'media'],
    ]);
});
