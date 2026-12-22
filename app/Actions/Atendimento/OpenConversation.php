<?php

namespace App\Actions\Atendimento;

use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Stage;
use App\Support\Ai\AiAvailability;
use Illuminate\Support\Facades\DB;

class OpenConversation
{
    public function __construct(private RecordConversationEvent $recordEvent) {}

    /**
     * Start a new conversation for the contact. Closed conversations stay closed; a returning
     * contact gets a fresh one, chained to the earlier ones by contact and opening time.
     */
    public function handle(Contact $contact, Stage $stage, bool $stageChosenByTeam = false): Conversation
    {
        // A stage the team picks by hand follows the rule of moving: none enters the stage of the AI while it is
        // stopped. The WhatsApp entry (no human stage to go to) and the simulator decide their stage themselves.
        if ($stageChosenByTeam && $stage->handled_by_ai && AiAvailability::isStopped()) {
            throw new ConversationActionNotAllowed('A IA está parada: não é possível abrir a conversa na etapa da IA');
        }

        return DB::transaction(function () use ($contact, $stage): Conversation {
            $locked = Contact::withTrashed()->lockForUpdate()->findOrFail($contact->id);

            if ($locked->trashed()) {
                throw new ConversationActionNotAllowed('Restaure o contato antes de abrir uma conversa');
            }

            if (Conversation::query()->open()->where('contact_id', $contact->id)->exists()) {
                throw new ConversationActionNotAllowed('O contato já tem uma conversa aberta');
            }

            $conversation = Conversation::query()->create([
                'contact_id' => $contact->id,
                'stage_id' => $stage->id,
                'assigned_user_id' => null,
                'last_message_preview' => null,
                'last_message_at' => null,
                'unread_count' => 0,
                'opened_at' => now(),
                'closed_at' => null,
                'closing_reason_id' => null,
                'summary' => null,
                'closed_by_user_id' => null,
                'handed_off_at' => null,
                'awaiting_reply_since' => null,
            ]);

            $this->recordEvent->handle($conversation, 'Conversa aberta');

            return $conversation;
        });
    }
}
