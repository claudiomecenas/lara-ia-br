<?php

namespace App\Actions\Atendimento;

use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Stage;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ReopenConversation
{
    public function __construct(
        private OpenConversation $openConversation,
        private RecordConversationEvent $recordEvent,
    ) {}

    /**
     * "Reabrir" never touches the closed conversation: it starts a new one for the same contact,
     * pending in the first human stage, so the team can talk again.
     */
    public function handle(Conversation $closed, User $actor): Conversation
    {
        if ($closed->isOpen()) {
            throw new ConversationActionNotAllowed('A conversa ainda está aberta');
        }

        $humanStage = Stage::firstHumanStage()
            ?? throw new ConversationActionNotAllowed('Nenhuma etapa de atendimento humano ativa');

        $contact = Contact::withTrashed()->findOrFail($closed->contact_id);

        return DB::transaction(function () use ($contact, $actor, $humanStage): Conversation {
            $conversation = $this->openConversation->handle($contact, $humanStage);
            $this->recordEvent->handle($conversation, "{$actor->name} reabriu o atendimento");

            return $conversation;
        });
    }
}
