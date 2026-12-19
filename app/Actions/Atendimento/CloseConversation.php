<?php

namespace App\Actions\Atendimento;

use App\Actions\Atendimento\Concerns\LocksConversation;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\ClosingReason;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CloseConversation
{
    use LocksConversation;

    public const int SUMMARY_MAX = 2000;

    public function __construct(private RecordConversationEvent $recordEvent) {}

    /**
     * Closing is final: the conversation never reopens. A new message from the contact
     * or "Reabrir" by the team starts a new conversation.
     */
    public function handle(Conversation $conversation, User $actor, ClosingReason $reason, string $summary): void
    {
        $summary = trim($summary);

        if ($summary === '') {
            throw new ConversationActionNotAllowed('Informe o resumo do atendimento');
        }

        if (mb_strlen($summary) > self::SUMMARY_MAX) {
            throw new ConversationActionNotAllowed('O resumo pode ter no máximo '.self::SUMMARY_MAX.' caracteres');
        }

        if (! $reason->is_active) {
            throw new ConversationActionNotAllowed('Motivo de fechamento inativo');
        }

        DB::transaction(function () use ($conversation, $actor, $reason, $summary): void {
            $locked = $this->lockConversation($conversation);

            if (! $locked->isOpen()) {
                throw new ConversationActionNotAllowed('A conversa já está fechada');
            }

            $locked->forceFill([
                'closed_at' => now(),
                'closing_reason_id' => $reason->id,
                'closed_by_user_id' => $actor->id,
                'summary' => $summary,
            ])->save();

            $this->recordEvent->handle($locked, "{$actor->name} fechou a conversa: {$reason->name}");
        });

        $conversation->refresh();
    }
}
