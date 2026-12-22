<?php

namespace App\Jobs;

use App\Services\N8n\N8nClient;
use App\Services\N8n\N8nUnavailable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Asks the n8n for the AI reply to a message the Meta webhook recorded (CT-03). The call is the same the team
 * makes with "Fazer a IA responder"; the address of the company comes from the client at the time of the call.
 * Each try sends a new access key, issued by the client; the key never enters the payload of the job.
 * The job neither reads nor writes the conversation: when the n8n stays down, `ai:watch-replies` warns the team
 * with the rules of today (RF-30). The three tries end in about 55 s, well before that watcher looks.
 */
class TriggerAiReply implements ShouldQueue
{
    use Queueable;

    public const string QUEUE = 'default';

    public const string FAILURE_LOG = 'Acionamento da IA falhou depois de todas as tentativas';

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 30];

    public function __construct(public int $conversationId, public int $messageId)
    {
        $this->onQueue(self::QUEUE);
    }

    /**
     * @throws N8nUnavailable so the queue tries again
     */
    public function handle(N8nClient $n8n): void
    {
        if (! $n8n->isConfigured()) {
            return;
        }

        $n8n->triggerReply($this->conversationId, $this->messageId);
    }

    /**
     * The message of the exception may carry what the n8n answered: only the ids and its class go to the log.
     */
    public function failed(?Throwable $exception): void
    {
        Log::error(self::FAILURE_LOG, [
            'conversation_id' => $this->conversationId,
            'message_id' => $this->messageId,
            'exception_class' => $exception === null ? null : $exception::class,
        ]);
    }
}
