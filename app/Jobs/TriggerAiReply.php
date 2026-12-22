<?php

namespace App\Jobs;

use App\Actions\Atendimento\HandOffFromAi;
use App\Enums\AiStopReason;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Conversation;
use App\Services\N8n\N8nClient;
use App\Services\N8n\N8nUnavailable;
use App\Support\Ai\AiAvailability;
use App\Support\Ai\AiSettings;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Asks the n8n for the AI reply to a message the Meta webhook recorded (CT-03). The call is the same the team
 * makes with "Fazer a IA responder"; the address of the company comes from the client at the time of the call.
 * Each try sends a new access key, issued by the client; the key never enters the payload of the job.
 * While the AI of the company is stopped the n8n is not called: a conversation still with the AI goes to the team,
 * with the note of the reason (RF-08). While it answers, the job neither reads nor writes the conversation: when
 * the n8n stays down, `ai:watch-replies` warns the team with the rules of today (RF-30). The three
 * tries end in about 55 s, well before that watcher looks.
 */
class TriggerAiReply implements ShouldQueue
{
    use Queueable;

    public const string QUEUE = 'default';

    public const string FAILURE_LOG = 'Acionamento da IA falhou depois de todas as tentativas';

    public const string HANDOFF_FAILURE_LOG = 'IA parada: conversa não transferida para a equipe';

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
    public function handle(N8nClient $n8n, HandOffFromAi $handOff): void
    {
        $stopReason = AiAvailability::stopReason();

        if ($stopReason !== null) {
            $this->handOff($handOff, $stopReason);

            return;
        }

        if (! $n8n->isConfigured()) {
            return;
        }

        $n8n->triggerReply($this->conversationId, $this->messageId);
    }

    /**
     * Only an open conversation of a real lead that is with the AI; the global scope leaves the simulator's out.
     */
    private function handOff(HandOffFromAi $handOff, AiStopReason $reason): void
    {
        $conversation = Conversation::query()->openWithAi()->whereKey($this->conversationId)->first();

        if ($conversation === null) {
            return;
        }

        try {
            $handOff->handle($conversation, $reason->note(), AiSettings::name());
        } catch (ConversationActionNotAllowed $exception) {
            Log::warning(self::HANDOFF_FAILURE_LOG, [
                'conversation_id' => $this->conversationId,
                'reason' => $exception->getMessage(),
            ]);
        }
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
