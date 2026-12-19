<?php

namespace App\Actions\Atendimento\Concerns;

use App\Actions\Atendimento\AcceptConversation;
use App\Actions\Atendimento\TransferConversation;
use App\Enums\DeliveryStatus;
use App\Enums\MessageKind;
use App\Enums\MessageType;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;

/**
 * What every message of the team does to a conversation, free text or template: writing to a
 * pending conversation accepts it, writing to a colleague's one takes it over, and the message
 * becomes the last activity. Call with the conversation locked, inside a transaction.
 *
 * @property-read AcceptConversation $acceptConversation
 * @property-read TransferConversation $transferConversation
 */
trait RecordsTeamMessage
{
    /**
     * @param  array<string, mixed>|null  $meta
     * @param  bool  $delivers  whether the message goes out over WhatsApp (starts as pending)
     * @param  string|null  $mediaPath  path on the media disk, for image, audio and document messages
     */
    protected function recordTeamMessage(Conversation $locked, User $user, string $body, ?array $meta, bool $delivers, MessageKind $kind = MessageKind::Text, ?string $mediaPath = null, ?string $mediaMime = null, ?int $replyToMessageId = null): Message
    {
        if ($locked->isPending()) {
            $this->acceptConversation->handle($locked, $user);
        } elseif ($locked->assigned_user_id !== null && $locked->assigned_user_id !== $user->id) {
            $this->transferConversation->handle($locked, $user, $user, markAwaiting: false);
            $locked->refresh();
        }

        $message = $locked->messages()->create([
            'type' => MessageType::Outbound,
            'kind' => $kind,
            'user_id' => $user->id,
            'sender_name' => $user->name,
            'body' => $body,
            'wamid' => null,
            'reply_to_message_id' => $replyToMessageId,
            'media_path' => $mediaPath,
            'media_mime' => $mediaMime,
            'meta' => $meta,
            'delivery_status' => $delivers ? DeliveryStatus::Pending : null,
            'delivery_error' => null,
        ]);

        $locked->recordActivity($message);
        $locked->forceFill(['unread_count' => 0])->save();

        return $message;
    }
}
