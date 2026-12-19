<?php

namespace App\Actions\Atendimento;

use App\Actions\Atendimento\Concerns\HarvestsEmailsAfterCommit;
use App\Actions\Atendimento\Concerns\LocksConversation;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Conversation;
use App\Models\Stage;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class TakeOverFromAi
{
    use HarvestsEmailsAfterCommit;
    use LocksConversation;

    public function __construct(
        private MoveConversation $moveConversation,
        private RecordConversationEvent $recordEvent,
    ) {}

    public function handle(Conversation $conversation, User $user): void
    {
        DB::transaction(function () use ($conversation, $user): void {
            $locked = $this->lockConversation($conversation);

            if (! $locked->isOpen() || ! $locked->isHandledByAi()) {
                throw new ConversationActionNotAllowed('A conversa não está com a IA');
            }

            $humanStage = Stage::aiHandoffStage()
                ?? throw new ConversationActionNotAllowed('Nenhuma etapa de atendimento humano ativa');

            $this->moveConversation->handle($locked, $humanStage, PHP_INT_MAX);
            $locked->forceFill(['assigned_user_id' => $user->id])->save();

            $this->recordEvent->handle($locked, "{$user->name} iniciou o atendimento humano");

            $this->harvestEmailsAfterCommit($locked);
        });

        $conversation->refresh();
    }
}
