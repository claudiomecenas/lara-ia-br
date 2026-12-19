<?php

namespace App\Actions\Atendimento;

use App\Actions\Atendimento\Concerns\LocksConversation;
use App\Enums\MessageKind;
use App\Enums\MessageType;
use App\Enums\SimulationOutcome;
use App\Events\ConversationClosedByAi;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\ClosingReason;
use App\Models\Conversation;
use App\Support\AiClosingReasons;
use App\Support\Realtime;
use Illuminate\Support\Facades\DB;

class CloseConversationByAi
{
    use LocksConversation;

    public function __construct(
        private RecordConversationEvent $recordEvent,
        private FinishSimulation $finishSimulation,
    ) {}

    /**
     * The AI closes a conversation it is handling, with a reason and the summary as an internal note.
     * When $needsReview is false (e.g. no reply) the closure is born reviewed and the team is not alerted.
     */
    public function handle(Conversation $conversation, string $reasonKey, string $summary, string $aiName, bool $needsReview = true): void
    {
        $summary = trim($summary);

        if ($summary === '') {
            throw new ConversationActionNotAllowed('Informe o resumo do atendimento');
        }

        if (mb_strlen($summary) > CloseConversation::SUMMARY_MAX) {
            throw new ConversationActionNotAllowed('O resumo pode ter no máximo '.CloseConversation::SUMMARY_MAX.' caracteres');
        }

        $reason = DB::transaction(function () use ($conversation, $reasonKey, $summary, $aiName, $needsReview): ClosingReason {
            $locked = $this->lockConversation($conversation);

            if (! $locked->isOpen() || ! $locked->isHandledByAi()) {
                throw new ConversationActionNotAllowed('A conversa não está com a IA');
            }

            $reason = AiClosingReasons::resolve($reasonKey);

            $locked->forceFill([
                'closed_at' => now(),
                'closing_reason_id' => $reason->id,
                'closed_by_user_id' => null,
                'closed_by_ai' => true,
                'ai_closure_reviewed_at' => $needsReview ? null : now(),
                'summary' => $summary,
                'unread_count' => 0,
                'handed_off_at' => null,
            ])->save();

            $locked->messages()->create([
                'type' => MessageType::Note,
                'kind' => MessageKind::Text,
                'user_id' => null,
                'sender_name' => $aiName,
                'body' => $summary,
                'wamid' => null,
                'reply_to_message_id' => null,
                'media_path' => null,
                'media_mime' => null,
                'meta' => null,
            ]);

            $this->recordEvent->handle($locked, "{$aiName} fechou a conversa: {$reason->name}");

            if ($needsReview && ! $locked->is_simulation) {
                Realtime::send(new ConversationClosedByAi($locked->id, $locked->contact->name, $reason->name, $aiName));
            }

            return $reason;
        });

        $conversation->refresh();

        if ($conversation->is_simulation) {
            $simulation = $conversation->simulation()->first();

            if ($simulation?->isOpen()) {
                $this->finishSimulation->handle($simulation, SimulationOutcome::Closed, $reason->name);
            }
        }
    }
}
