<?php

use App\Enums\AiStopReason;
use App\Enums\MessageType;
use App\Jobs\TriggerAiReply;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Services\N8n\HttpN8nClient;
use App\Services\N8n\N8nClient;
use App\Services\N8n\N8nUnavailable;
use App\Services\N8n\UnconfiguredN8nClient;
use App\Support\Ai\AiAccessKeys;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeN8nClient;

beforeEach(function () {
    $this->n8n = new FakeN8nClient;
    app()->instance(N8nClient::class, $this->n8n);
    $this->conversation = Conversation::factory()->for(Stage::factory()->handledByAi())->create();
    $this->message = Message::factory()->for($this->conversation)->create(['type' => 'inbound', 'body' => 'Quero saber do frete para Campinas']);
    $this->run = fn () => app()->call([new TriggerAiReply($this->conversation->id, $this->message->id), 'handle']);
});

it('declares three tries, waits of 10 and 30 seconds and the default queue', function () {
    $job = new TriggerAiReply(1, 2);

    expect($job->tries)->toBe(3)
        ->and($job->backoff)->toBe([10, 30])
        ->and($job->queue)->toBe('default')
        ->and($job->conversationId)->toBe(1)
        ->and($job->messageId)->toBe(2);
});

it('asks the n8n once for a reply with the two ids', function () {
    ($this->run)();

    expect($this->n8n->calls())->toBe([['conversation_id' => $this->conversation->id, 'message_id' => $this->message->id]]);
});

it('does nothing when the n8n is not configured', function () {
    app()->instance(N8nClient::class, new UnconfiguredN8nClient);

    expect(fn () => ($this->run)())->not->toThrow(N8nUnavailable::class)
        ->and($this->n8n->calls())->toBe([]);
});

it('hands the conversation off to the team in place of calling the n8n when the AI is off', function () {
    turnAiOff();
    useAiConfiguration(['name' => 'Lia Inventada']);
    $stage = Stage::factory()->create();

    ($this->run)();

    $this->conversation->refresh();
    $note = Message::query()->where('conversation_id', $this->conversation->id)->where('type', MessageType::Note)->sole();

    expect($this->n8n->calls())->toBe([])
        ->and($this->conversation->stage_id)->toBe($stage->id)
        ->and($this->conversation->assigned_user_id)->toBeNull()
        ->and($note->body)->toBe(AiStopReason::Disabled->note())
        ->and($note->sender_name)->toBe('Lia Inventada');
});

it('hands off even when the n8n is not configured', function () {
    turnAiOff();
    app()->instance(N8nClient::class, new UnconfiguredN8nClient);
    $stage = Stage::factory()->create();

    ($this->run)();

    expect($this->conversation->refresh()->stage_id)->toBe($stage->id);
});

it('neither calls the n8n nor touches a conversation that is not an open one of the AI, with the AI off', function (Closure $change) {
    turnAiOff();
    Stage::factory()->create();
    $change($this->conversation);
    $read = fn (): array => Conversation::withSimulations()->findOrFail($this->conversation->id)->getAttributes();
    $before = $read();

    ($this->run)();

    expect($this->n8n->calls())->toBe([])
        ->and($read())->toBe($before)
        ->and(Message::query()->where('type', MessageType::Note)->count())->toBe(0);
})->with([
    'closed' => [fn (Conversation $conversation) => $conversation->forceFill(['closed_at' => now()])->save()],
    'simulated' => [fn (Conversation $conversation) => $conversation->forceFill(['is_simulation' => true])->save()],
    'with the team' => [fn (Conversation $conversation) => $conversation->forceFill(['stage_id' => Stage::factory()->create()->id])->save()],
]);

it('logs the id and does not try again when the team has no stage to receive the conversation', function () {
    turnAiOff();
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
        $logged[] = [$event->message, $event->context['conversation_id'] ?? null];
    });

    ($this->run)();

    expect($logged)->toBe([[TriggerAiReply::HANDOFF_FAILURE_LOG, $this->conversation->id]])
        ->and($this->n8n->calls())->toBe([])
        ->and($this->conversation->refresh()->isHandledByAi())->toBeTrue();
});

it('lets the n8n failure go up so the queue tries again', function () {
    $this->n8n->failing();

    expect(fn () => ($this->run)())->toThrow(N8nUnavailable::class);
    expect($this->n8n->calls())->toHaveCount(1);
});

it('fails only the first given calls', function () {
    $this->n8n->failingTimes(2);

    expect(fn () => ($this->run)())->toThrow(N8nUnavailable::class)
        ->and(fn () => ($this->run)())->toThrow(N8nUnavailable::class);

    ($this->run)();

    expect($this->n8n->calls())->toHaveCount(3);
});

it('sends a new access key on each of the three tries', function () {
    app()->instance(N8nClient::class, new HttpN8nClient('https://n8n.test/webhook/resposta', 'segredo-da-plataforma', 5));
    Http::fake(['n8n.test/*' => Http::sequence()->pushStatus(500)->pushStatus(503)->push(['ok' => true])]);

    expect(fn () => ($this->run)())->toThrow(N8nUnavailable::class)
        ->and(fn () => ($this->run)())->toThrow(N8nUnavailable::class);

    ($this->run)();

    $keys = Http::recorded()->map(fn (array $pair): string => $pair[0]['access_key']);

    expect($keys)->toHaveCount(3)
        ->and($keys->unique())->toHaveCount(3)
        ->and($keys->map(fn (string $key): ?int => AiAccessKeys::resolve($key)?->conversation_id)->unique()->all())
        ->toBe([$this->conversation->id]);
});

it('logs the final failure with the ids and no content, and leaves the conversation untouched', function () {
    $before = $this->conversation->fresh()?->getAttributes();
    $messagesBefore = Message::query()->where('conversation_id', $this->conversation->id)->count();

    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
        $logged[] = ['level' => $event->level, 'line' => $event->message.' '.json_encode($event->context)];
    });

    (new TriggerAiReply($this->conversation->id, $this->message->id))->failed(new N8nUnavailable('n8n respondeu HTTP 500: Quero saber do frete'));

    expect($logged)->toHaveCount(1)
        ->and($logged[0]['level'])->toBe('error')
        ->and($logged[0]['line'])->toContain((string) $this->conversation->id)
        ->and($logged[0]['line'])->toContain((string) $this->message->id)
        ->and($logged[0]['line'])->not->toContain('frete')
        ->and($this->conversation->fresh()?->getAttributes())->toBe($before)
        ->and(Message::query()->where('conversation_id', $this->conversation->id)->count())->toBe($messagesBefore);
});
