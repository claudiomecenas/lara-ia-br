<?php

namespace App\Actions\Atendimento;

use App\Actions\Atendimento\Concerns\LocksConversation;
use App\Enums\MessageKind;
use App\Enums\MessageType;
use App\Events\MessageReceived;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Scopes\NotLegacy;
use App\Models\WhatsappNumber;
use App\Support\InboundWhatsappMessage;
use App\Support\Realtime;
use Illuminate\Support\Facades\DB;

class RecordInboundMessage
{
    use LocksConversation;

    /**
     * Store a customer message. Closed conversations refuse it: the caller opens a new one.
     * With the WhatsApp DTO, the kind, Meta id and media details are stored as well, and with
     * the company number it arrived by, that number: the 24 hour window is counted per number.
     */
    public function handle(Conversation $conversation, string $body, ?InboundWhatsappMessage $inbound = null, ?WhatsappNumber $number = null): Message
    {
        $message = DB::transaction(function () use ($conversation, $body, $inbound, $number): Message {
            $locked = $this->lockConversation($conversation);

            if (! $locked->isOpen()) {
                throw new ConversationActionNotAllowed('A conversa está fechada');
            }

            $message = $locked->messages()->create([
                'type' => MessageType::Inbound,
                'kind' => $inbound === null ? MessageKind::Text : $inbound->kind,
                'user_id' => null,
                'sender_name' => null,
                'body' => $body,
                'wamid' => $inbound?->wamid,
                'reply_to_message_id' => $this->quotedMessageId($locked, $inbound),
                'media_path' => null,
                'media_mime' => null,
                'meta' => $inbound === null || $inbound->meta === [] ? null : $inbound->meta,
                'whatsapp_number_id' => $number?->id,
            ]);

            $locked->recordActivity($message);
            $locked->increment('unread_count');

            // Simulação nunca avisa a equipe, nem depois de transferida.
            if (! $locked->isHandledByAi() && ! $locked->is_simulation) {
                Realtime::send(MessageReceived::for($locked, $body));
            }

            return $message;
        });

        $conversation->refresh();

        return $message;
    }

    /**
     * The message the client quoted, when it is one of this contact's own (any of their
     * conversations, closed and legacy included). Anything else is simply no reference.
     */
    private function quotedMessageId(Conversation $conversation, ?InboundWhatsappMessage $inbound): ?int
    {
        if ($inbound === null || $inbound->replyToWamid === null) {
            return null;
        }

        $id = Message::query()
            ->where('wamid', $inbound->replyToWamid)
            ->whereHas('conversation', fn ($query) => $query
                ->withoutGlobalScope(NotLegacy::class)
                ->where('contact_id', $conversation->contact_id))
            ->value('id');

        return is_int($id) ? $id : null;
    }
}
