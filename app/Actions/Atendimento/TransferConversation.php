<?php

namespace App\Actions\Atendimento;

use App\Actions\Atendimento\Concerns\HarvestsEmailsAfterCommit;
use App\Actions\Atendimento\Concerns\LocksConversation;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class TransferConversation
{
    use HarvestsEmailsAfterCommit;
    use LocksConversation;

    public function __construct(
        private RecordConversationEvent $recordEvent,
        private MoveConversation $moveConversation,
        private AddConversationNote $addNote,
    ) {}

    /**
     * Transfer a conversation to another stage, another attendant or both. Changing only the stage
     * leaves the conversation without attendant. The transferred conversation waits for a reply,
     * unless $markAwaiting is false (taking it over by replying, where the reply clears the wait).
     */
    public function handle(Conversation $conversation, User $actor, ?User $target = null, ?Stage $stage = null, ?string $note = null, bool $markAwaiting = true): void
    {
        DB::transaction(function () use ($conversation, $actor, $target, $stage, $note, $markAwaiting): void {
            $locked = $this->lockConversation($conversation);

            if (! $locked->isWritable()) {
                throw new ConversationActionNotAllowed('Esta conversa não pode ser transferida');
            }

            if ($stage?->id === $locked->stage_id) {
                $stage = null;
            }

            if ($target === null && $stage === null) {
                throw new ConversationActionNotAllowed('Escolha a etapa, o atendente ou os dois');
            }

            if ($stage?->handled_by_ai) {
                throw new ConversationActionNotAllowed('Não é possível transferir para a etapa da IA');
            }

            if ($stage !== null && ! $stage->is_active) {
                throw new ConversationActionNotAllowed('Esta etapa está inativa');
            }

            if ($stage === null && $locked->assigned_user_id === $target->id) {
                throw new ConversationActionNotAllowed('A conversa já está com este atendente');
            }

            $previous = $locked->assignee;

            if ($stage !== null) {
                $this->moveConversation->handle($locked, $stage, 0);
            }

            $locked->forceFill([
                'assigned_user_id' => $target?->id,
                'awaiting_reply_since' => $markAwaiting ? ($locked->awaiting_reply_since ?? now()) : $locked->awaiting_reply_since,
            ])->save();

            $this->recordEvent->handle($locked, $this->eventBody($actor, $target, $stage, $previous));

            if ($note !== null && trim($note) !== '') {
                $this->addNote->handle($locked, $actor, $note, Message::NOTE_TRANSFER);
            }

            $this->harvestEmailsAfterCommit($locked);
        });

        $conversation->refresh();
    }

    private function eventBody(User $actor, ?User $target, ?Stage $stage, ?User $previous): string
    {
        if ($target === null) {
            return "{$actor->name} transferiu a conversa para {$stage?->name}";
        }

        if ($previous?->id === $target->id) {
            return "{$actor->name} transferiu a conversa para {$stage?->name}, com {$target->name}";
        }

        $body = $previous === null
            ? "Atendimento atribuído a {$target->name}"
            : "Atendimento transferido de {$previous->name} para {$target->name}";

        return $stage === null ? $body : "{$body}, em {$stage->name}";
    }
}
