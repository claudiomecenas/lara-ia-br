<?php

namespace App\Jobs;

use App\Actions\Atendimento\HandOffFromAi;
use App\Enums\AiStopReason;
use App\Models\Conversation;
use App\Support\Ai\AiAvailability;
use App\Support\Ai\AiSettings;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Hands off to the team every open conversation the AI has, once the AI of the company stops. The simulator's
 * conversations stay where they are. Each conversation is handed off on its own: one that fails goes to the log
 * and does not hold the others back. Running it again only finds what is still with the AI, so a run cut short by
 * the worker is picked up by the next try.
 */
class HandOffOpenAiConversations implements ShouldQueue
{
    use Queueable;

    public const string QUEUE = 'default';

    public const string FAILURE_LOG = 'Transferência em massa da IA: conversa não transferida';

    public int $tries = 3;

    public function __construct(public AiStopReason $reason)
    {
        $this->onQueue(self::QUEUE);
    }

    public function handle(HandOffFromAi $handOff): void
    {
        // The AI may answer again by the time the job runs (turned back on, a higher cap): nothing to hand off then.
        if (! AiAvailability::isStopped()) {
            return;
        }

        $aiName = AiSettings::name();

        foreach (Conversation::query()->openWithAi()->orderBy('id')->pluck('id') as $id) {
            try {
                $handOff->handle(Conversation::query()->whereKey($id)->firstOrFail(), $this->reason->note(), $aiName);
            } catch (Throwable $exception) {
                // The message of an unexpected exception may carry the content: only its class goes to the log.
                Log::warning(self::FAILURE_LOG, ['conversation_id' => $id, 'exception_class' => $exception::class]);
            }
        }
    }
}
