<?php

namespace App\Actions\Atendimento;

use App\Actions\Atendimento\Concerns\LocksConversation;
use App\Enums\DeliveryStatus;
use App\Enums\MessageKind;
use App\Enums\MessageType;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Exceptions\Atendimento\StaleAiReply;
use App\Jobs\DeliverWhatsappMessage;
use App\Models\AiAccessKey;
use App\Models\Conversation;
use App\Models\Message;
use App\Support\Ai\AiReplyContext;
use App\Support\Ai\AiUsageMeter;
use Illuminate\Support\Facades\DB;
use Throwable;

class RecordAiMessage
{
    use LocksConversation;

    /**
     * Records a reply of the AI and, in a real conversation, sends it to the lead after the commit. Each access key
     * records one reply: a repetition gets the first one back. A reply to a message the lead has already followed
     * with a newer one is refused with `StaleAiReply`. Only a reply recorded now, real or simulated,
     * counts in the usage of the month; the monthly cap never refuses one.
     */
    public function handle(Conversation $conversation, string $body, string $aiName, ?string $wamid = null, ?AiReplyContext $context = null): Message
    {
        $message = DB::transaction(function () use ($conversation, $body, $aiName, $wamid, $context): Message {
            $locked = $this->lockConversation($conversation);
            $key = $context?->accessKeyId === null
                ? null
                : AiAccessKey::query()->lockForUpdate()->find($context->accessKeyId);

            if ($key?->recorded_message_id !== null) {
                return Message::query()->findOrFail($key->recorded_message_id);
            }

            // Whoever brings the id Meta gave has already sent the reply: it is recorded, not sent again.
            $alreadySent = $wamid !== null;

            // The n8n retries right after sending: the message already recorded answers the retry,
            // even if the conversation has left the AI meanwhile.
            if ($wamid !== null) {
                $existing = Message::query()->where('wamid', $wamid)->first();

                if ($existing !== null && $existing->conversation_id === $locked->id && $existing->type === MessageType::Ai) {
                    return $existing;
                }

                // Already used by another message (another conversation, or not a reply of the AI):
                // the lead has the reply, so record it without the id.
                if ($existing !== null) {
                    $wamid = null;
                }
            }

            if ($context?->leadMessageId !== null && $this->leadWroteAfter($locked, $context->leadMessageId)) {
                throw new StaleAiReply;
            }

            if (! $locked->isOpen() || ! $locked->isHandledByAi()) {
                throw new ConversationActionNotAllowed('A conversa não está com a IA');
            }

            $message = $locked->messages()->create([
                'type' => MessageType::Ai,
                'kind' => MessageKind::Text,
                'user_id' => null,
                'sender_name' => $aiName,
                'body' => $body,
                'wamid' => $wamid,
                'reply_to_message_id' => null,
                'media_path' => null,
                'media_mime' => null,
                'meta' => null,
                'delivery_status' => match (true) {
                    $locked->is_simulation => null,
                    $alreadySent => DeliveryStatus::Sent,
                    default => DeliveryStatus::Pending,
                },
            ]);

            $key?->forceFill(['recorded_message_id' => $message->id])->save();

            $locked->recordActivity($message);

            return $message;
        });

        if ($message->wasRecentlyCreated && $message->delivery_status === DeliveryStatus::Pending) {
            DeliverWhatsappMessage::dispatch($message->id)->afterCommit();
        }

        if ($message->wasRecentlyCreated) {
            $this->countUsageAfterCommit($context);
        }

        $conversation->refresh();

        return $message;
    }

    /**
     * The reply is already recorded and on its way: a failure to count it is reported and never reaches the caller.
     */
    private function countUsageAfterCommit(?AiReplyContext $context): void
    {
        DB::afterCommit(function () use ($context): void {
            try {
                AiUsageMeter::record($context->inputTokens ?? 0, $context->outputTokens ?? 0);
            } catch (Throwable $exception) {
                report($exception);
            }
        });
    }

    private function leadWroteAfter(Conversation $conversation, int $messageId): bool
    {
        return $conversation->messages()
            ->where('type', MessageType::Inbound)
            ->where('id', '>', $messageId)
            ->exists();
    }
}
