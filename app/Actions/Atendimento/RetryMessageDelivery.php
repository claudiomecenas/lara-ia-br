<?php

namespace App\Actions\Atendimento;

use App\Actions\Atendimento\Concerns\ChecksWhatsappDelivery;
use App\Actions\Atendimento\Concerns\LocksConversation;
use App\Enums\DeliveryStatus;
use App\Enums\MessageType;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Jobs\DeliverWhatsappMessage;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class RetryMessageDelivery
{
    use ChecksWhatsappDelivery;
    use LocksConversation;

    /**
     * Send again a message whose delivery failed, or that has been stuck as sending for minutes
     * (lost job, no worker on the queue). It is a new delivery: the id Meta gave the
     * failed one goes to the history of the message, and a late status of it is ignored.
     * A reply of the AI goes out again whoever attends the open conversation, the AI included.
     */
    public function handle(Message $message, User $user): Message
    {
        $retried = DB::transaction(function () use ($message): Message {
            $conversation = $this->lockConversation($message->conversation);
            $locked = Message::query()->lockForUpdate()->findOrFail($message->id);

            $isAiReply = $locked->type === MessageType::Ai;

            if ((! $isAiReply && $locked->type !== MessageType::Outbound) || ! ($locked->isDeliveryFailed() || $locked->isDeliveryStuck())) {
                throw new ConversationActionNotAllowed('Esta mensagem não está com falha de envio');
            }

            if (! ($isAiReply ? $conversation->isOpen() : $conversation->isWritable())) {
                throw new ConversationActionNotAllowed('Esta conversa não aceita mensagens');
            }

            $this->ensureSendingNumber($conversation);

            if (! isset($locked->meta['template'])) {
                $this->ensureWindowOpen($conversation);
            }

            $meta = $locked->meta ?? [];

            if (isset($meta['delivery'])) {
                $meta['delivery'] = [...((array) $meta['delivery']), 'sending' => false];
            }

            if ($locked->wamid !== null) {
                $delivery = (array) ($meta['delivery'] ?? []);
                $delivery['previous_wamids'] = [...((array) ($delivery['previous_wamids'] ?? [])), $locked->wamid];
                $meta['delivery'] = $delivery;
            }

            $locked->forceFill([
                'wamid' => null,
                'delivery_status' => DeliveryStatus::Pending,
                'delivery_error' => null,
                'meta' => $meta === [] ? null : $meta,
            ])->save();

            if ($isAiReply) {
                $conversation->recordAiReplyRetry($locked);
            }

            return $locked;
        });

        DeliverWhatsappMessage::dispatch($retried->id)->afterCommit();

        return $retried;
    }
}
