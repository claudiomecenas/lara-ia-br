<?php

namespace App\Actions\Atendimento;

use App\Actions\Atendimento\Concerns\LocksConversation;
use App\Enums\AiStopReason;
use App\Enums\MessageType;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Services\N8n\N8nClient;
use App\Services\N8n\N8nUnavailable;
use App\Support\Ai\AiAvailability;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class RequestAiReply
{
    use LocksConversation;

    private const int REPEAT_AFTER_MINUTES = 2;

    public function __construct(
        private RecordConversationEvent $recordEvent,
        private N8nClient $n8n,
        private RetryMessageDelivery $retryDelivery,
    ) {}

    /**
     * "Fazer a IA responder": asks the n8n for a new reply to the last message of the lead, after the commit.
     * When her last reply did not go out, that same reply is sent again and the n8n is not called.
     * The failure mark leaves the bell while the AI tries; ai:watch-replies marks it again if she stays silent.
     */
    public function handle(Conversation $conversation, User $actor): void
    {
        /** @var array{0: int, 1: CarbonImmutable|null}|null $request null when the failed reply is sent again */
        $request = DB::transaction(function () use ($conversation, $actor): ?array {
            $locked = $this->lockConversation($conversation);

            if (! $locked->isOpen()) {
                throw new ConversationActionNotAllowed('A conversa já está fechada');
            }

            if (! $locked->isHandledByAi()) {
                throw new ConversationActionNotAllowed('A conversa não está com a IA');
            }

            if ($locked->awaiting_reply_since === null) {
                throw new ConversationActionNotAllowed('O lead não espera resposta');
            }

            if (! $locked->whatsappWindowOpen()) {
                throw new ConversationActionNotAllowed('A janela de 24 horas do WhatsApp está fechada');
            }

            if ($locked->ai_reply_requested_at !== null && $locked->ai_reply_requested_at->isAfter(now()->subMinutes(self::REPEAT_AFTER_MINUTES))) {
                throw new ConversationActionNotAllowed('A IA já foi chamada; aguarde um pouco');
            }

            $messageId = $locked->messages()->where('type', MessageType::Inbound)->latest('id')->value('id');

            if (! is_int($messageId)) {
                throw new ConversationActionNotAllowed('O lead não espera resposta');
            }

            $failedReply = $this->failedLastReply($locked);

            // Sending again a reply already recorded is not a call to the AI; a new call waits while it is stopped.
            if ($failedReply === null && AiAvailability::isStopped()) {
                throw new ConversationActionNotAllowed(AiAvailability::stopReason() === AiStopReason::MonthlyCapReached
                    ? 'A IA chegou ao teto do mês; responda pela equipe'
                    : 'A IA está desligada; responda pela equipe');
            }

            $previous = [$messageId, $locked->ai_reply_failed_at];

            $locked->forceFill(['ai_reply_requested_at' => now(), 'ai_reply_failed_at' => null])->save();
            $this->recordEvent->handle($locked, "{$actor->name} pediu que a IA respondesse");

            if ($failedReply !== null) {
                $this->retryDelivery->handle($failedReply, $actor);

                return null;
            }

            return $previous;
        });

        if ($request === null) {
            $conversation->refresh();

            return;
        }

        [$messageId, $previousFailure] = $request;

        try {
            $this->n8n->triggerReply($conversation->id, $messageId);
        } catch (N8nUnavailable $e) {
            // The request time stays: a call that timed out may still have reached the n8n, so the AI gets
            // her minutes before the watcher warns again. The mark comes back (the saving hook drops it if the
            // conversation left the AI meanwhile).
            DB::transaction(function () use ($conversation, $previousFailure, $e): void {
                $locked = $this->lockConversation($conversation);
                $locked->forceFill(['ai_reply_failed_at' => $previousFailure])->save();
                $this->recordEvent->handle($locked, 'Não foi possível chamar a IA: '.$e->getMessage());
            });

            throw new ConversationActionNotAllowed('Não foi possível chamar a IA agora');
        } finally {
            $conversation->refresh();
        }
    }

    /**
     * The last reply of the AI, only when it did not reach the lead.
     */
    private function failedLastReply(Conversation $conversation): ?Message
    {
        $last = $conversation->messages()->where('type', MessageType::Ai)->latest('id')->first();

        return $last !== null && $last->isDeliveryFailed() ? $last : null;
    }
}
