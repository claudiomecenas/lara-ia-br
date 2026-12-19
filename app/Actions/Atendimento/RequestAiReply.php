<?php

namespace App\Actions\Atendimento;

use App\Actions\Atendimento\Concerns\LocksConversation;
use App\Enums\MessageType;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Conversation;
use App\Models\User;
use App\Services\N8n\N8nClient;
use App\Services\N8n\N8nUnavailable;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class RequestAiReply
{
    use LocksConversation;

    private const int REPEAT_AFTER_MINUTES = 2;

    public function __construct(
        private RecordConversationEvent $recordEvent,
        private N8nClient $n8n,
    ) {}

    /**
     * "Fazer a Bela responder": asks the n8n for a new reply to the last message of the lead, after the commit.
     * The failure mark leaves the bell while the Bela tries; bela:watch-replies marks it again if she stays silent.
     */
    public function handle(Conversation $conversation, User $actor): void
    {
        $aiName = (string) config('services.n8n.ai_name');

        /** @var array{0: int, 1: CarbonImmutable|null} $request */
        $request = DB::transaction(function () use ($conversation, $actor, $aiName): array {
            $locked = $this->lockConversation($conversation);

            if (! $locked->isOpen()) {
                throw new ConversationActionNotAllowed('A conversa já está fechada');
            }

            if (! $locked->isHandledByAi()) {
                throw new ConversationActionNotAllowed("A conversa não está com a {$aiName}");
            }

            if ($locked->awaiting_reply_since === null) {
                throw new ConversationActionNotAllowed('O lead não espera resposta');
            }

            if (! $locked->whatsappWindowOpen()) {
                throw new ConversationActionNotAllowed('A janela de 24 horas do WhatsApp está fechada');
            }

            if ($locked->ai_reply_requested_at !== null && $locked->ai_reply_requested_at->isAfter(now()->subMinutes(self::REPEAT_AFTER_MINUTES))) {
                throw new ConversationActionNotAllowed("A {$aiName} já foi chamada; aguarde um pouco");
            }

            $messageId = $locked->messages()->where('type', MessageType::Inbound)->latest('id')->value('id');

            if (! is_int($messageId)) {
                throw new ConversationActionNotAllowed('O lead não espera resposta');
            }

            $previous = [$messageId, $locked->ai_reply_failed_at];

            $locked->forceFill(['ai_reply_requested_at' => now(), 'ai_reply_failed_at' => null])->save();
            $this->recordEvent->handle($locked, "{$actor->name} pediu que a {$aiName} respondesse");

            return $previous;
        });

        [$messageId, $previousFailure] = $request;

        try {
            $this->n8n->triggerReply($conversation->id, $messageId);
        } catch (N8nUnavailable $e) {
            // The request time stays: a call that timed out may still have reached the n8n, so the Bela gets
            // her minutes before the watcher warns again. The mark comes back (the saving hook drops it if the
            // conversation left the Bela meanwhile).
            DB::transaction(function () use ($conversation, $previousFailure, $aiName, $e): void {
                $locked = $this->lockConversation($conversation);
                $locked->forceFill(['ai_reply_failed_at' => $previousFailure])->save();
                $this->recordEvent->handle($locked, "Não foi possível chamar a {$aiName}: ".$e->getMessage());
            });

            throw new ConversationActionNotAllowed("Não foi possível chamar a {$aiName} agora");
        } finally {
            $conversation->refresh();
        }
    }
}
