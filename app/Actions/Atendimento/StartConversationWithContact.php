<?php

namespace App\Actions\Atendimento;

use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Stage;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class StartConversationWithContact
{
    public function __construct(
        private OpenConversation $openConversation,
        private RecordConversationEvent $recordEvent,
    ) {}

    /**
     * Someone of the team wants to talk to a contact. With a conversation already open, that is
     * the one (untouched, whoever holds it): there is only one open conversation per contact.
     * Otherwise a new one is opened in the first human stage, never with the AI, already assigned
     * to who started it. The client has not written, so it starts outside the 24h WhatsApp window.
     */
    public function handle(Contact $contact, User $user): Conversation
    {
        if ($contact->is_simulation) {
            throw new ConversationActionNotAllowed('Contatos do simulador não recebem conversas');
        }

        return DB::transaction(function () use ($contact, $user): Conversation {
            // Same lock the WhatsApp entry takes: a message arriving now cannot open a second conversation.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', [$contact->phone]);

            $open = Conversation::query()->open()->where('contact_id', $contact->id)->first();

            if ($open !== null) {
                return $open;
            }

            $stage = Stage::firstHumanStage()
                ?? throw new ConversationActionNotAllowed('Nenhuma etapa de atendimento ativa para abrir a conversa');

            $conversation = $this->openConversation->handle($contact, $stage);
            $conversation->forceFill(['assigned_user_id' => $user->id])->save();
            $this->recordEvent->handle($conversation, "{$user->name} iniciou a conversa");

            return $conversation;
        });
    }
}
