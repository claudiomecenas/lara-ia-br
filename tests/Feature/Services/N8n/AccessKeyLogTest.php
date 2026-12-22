<?php

use App\Actions\Atendimento\SendSimulatedLeadMessage;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Jobs\TriggerAiReply;
use App\Models\AiAccessKey;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Simulation;
use App\Services\N8n\N8nUnavailable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

/**
 * The access key goes in the body of the call to the n8n and nowhere else.
 */
beforeEach(function () {
    config([
        'services.n8n.simulation_webhook_url' => 'https://n8n.test/webhook/resposta',
        'services.n8n.platform_secret' => 'segredo-da-plataforma',
    ]);

    $this->keys = [];
    $this->logged = [];

    Event::listen(MessageLogged::class, function (MessageLogged $event): void {
        $exception = $event->context['exception'] ?? null;

        $this->logged[] = $event->message
            .print_r(array_diff_key($event->context, ['exception' => true]), true)
            .($exception instanceof Throwable ? writtenException($exception) : '');
    });

    $this->answerWith = function (Closure $answer): void {
        Http::fake(['n8n.test/*' => function (Request $request) use ($answer) {
            $this->keys[] = $request['access_key'];

            return $answer();
        }]);
    };
});

/**
 * Everything a log could write of the exception and of the ones before it: message, trace and its arguments.
 */
function writtenException(Throwable $exception): string
{
    $written = '';

    for ($current = $exception; $current !== null; $current = $current->getPrevious()) {
        $written .= (string) $current;

        foreach ($current->getTrace() as $frame) {
            foreach ($frame['args'] ?? [] as $argument) {
                $written .= is_scalar($argument) || is_array($argument) ? json_encode($argument, JSON_PARTIAL_OUTPUT_ON_ERROR) : '';
            }
        }
    }

    return $written;
}

dataset('answers of the n8n', [
    'accepted' => [fn () => Http::response(['ok' => true])],
    'http 500' => [fn () => Http::response('erro', 500)],
    'connection lost' => [fn () => throw new ConnectionException('cURL error 28: tempo esgotado')],
]);

it('never writes the key in a log, the exception or its trace, up to the last failure of the job', function (Closure $answer) {
    ($this->answerWith)($answer);
    $conversation = Conversation::factory()->create();
    $message = Message::factory()->for($conversation)->create();
    $job = new TriggerAiReply($conversation->id, $message->id);
    $exception = null;

    try {
        app()->call([$job, 'handle']);
    } catch (N8nUnavailable $e) {
        $exception = $e;
        report($e);
        $job->failed($e);
    }

    $written = implode("\n", $this->logged).($exception === null ? '' : writtenException($exception));

    expect($this->keys)->toHaveCount(1)
        ->and($this->keys[0])->toBeString()->not->toBeEmpty()
        ->and($this->logged)->toHaveCount($exception === null ? 0 : 2)
        ->and($written)->not->toContain($this->keys[0])
        // A trace cuts its texts short: not even the beginning of the key may be there.
        ->not->toContain(substr($this->keys[0], 0, 12))
        ->and(serialize($job))->not->toContain($this->keys[0]);
})->with('answers of the n8n');

it('never writes the key in the event of the conversation when the call fails', function () {
    ($this->answerWith)(fn () => Http::response('erro', 500));
    $simulation = Simulation::factory()->create();

    expect(fn () => app(SendSimulatedLeadMessage::class)->handle($simulation, 'Oi'))
        ->toThrow(ConversationActionNotAllowed::class, 'Não foi possível acionar a IA');

    $bodies = Message::query()->where('conversation_id', $simulation->conversation_id)->pluck('body')->implode("\n");

    expect($this->keys)->toHaveCount(1)
        ->and($bodies)->toContain('Não foi possível acionar a IA: n8n respondeu HTTP 500')
        ->not->toContain($this->keys[0])
        ->and(AiAccessKey::query()->sole()->conversation_id)->toBe($simulation->conversation_id);
});
