<?php

namespace App\Actions\Atendimento;

use App\Actions\Atendimento\Concerns\ChecksReplyTarget;
use App\Actions\Atendimento\Concerns\ChecksWhatsappDelivery;
use App\Actions\Atendimento\Concerns\LocksConversation;
use App\Actions\Atendimento\Concerns\RecordsTeamMessage;
use App\Enums\DeliveryStatus;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Jobs\DeliverWhatsappMessage;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Services\Whatsapp\WhatsappCloudApi;
use Illuminate\Support\Facades\DB;

class SendAgentMessage
{
    use ChecksReplyTarget;
    use ChecksWhatsappDelivery;
    use LocksConversation;
    use RecordsTeamMessage;

    public function __construct(
        private AcceptConversation $acceptConversation,
        private TransferConversation $transferConversation,
        private WhatsappCloudApi $whatsapp,
    ) {}

    /**
     * Store an attendant reply and, with WhatsApp configured, queue its delivery to the contact.
     * Replying to a pending conversation accepts it first; replying to a colleague's conversation,
     * of any role, hands it over to the sender. Free text only goes out inside the 24 hour window.
     */
    public function handle(Conversation $conversation, User $user, string $body, ?int $replyToMessageId = null): Message
    {
        $message = DB::transaction(function () use ($conversation, $user, $body, $replyToMessageId): Message {
            $locked = $this->lockConversation($conversation);

            if (! $locked->isWritable()) {
                throw new ConversationActionNotAllowed('Esta conversa não aceita mensagens');
            }

            $replyTo = $this->replyTarget($locked, $replyToMessageId);

            // Simulated conversations run this Action too and never reach WhatsApp.
            $delivers = ! $locked->is_simulation && $this->whatsapp->isConfigured();

            if ($delivers) {
                $this->ensureSendingNumber($locked);
                $this->ensureWindowOpen($locked);
            }

            return $this->recordTeamMessage($locked, $user, $body, null, $delivers, replyToMessageId: $replyTo);
        });

        if ($message->delivery_status === DeliveryStatus::Pending) {
            DeliverWhatsappMessage::dispatch($message->id)->afterCommit();
        }

        $conversation->refresh();

        return $message;
    }
}
