<?php

namespace App\Support;

use App\Enums\MessageType;
use App\Models\Message;

/**
 * Which chat bubbles run together: messages in a row from the same author (same type and sender), on the
 * same local day and at most MAX_GAP_MINUTES apart. The name shows once per run and the gaps inside it
 * are tighter. Events and notes break a run and stand alone.
 */
final class MessageGroups
{
    public const int MAX_GAP_MINUTES = 10;

    private const array GROUPABLE = [MessageType::Inbound, MessageType::Outbound, MessageType::Ai];

    /**
     * @param  iterable<Message>  $messages  in chronological order
     * @return array<int, array{first: bool, last: bool}> keyed by message id
     */
    public static function of(iterable $messages): array
    {
        $groups = [];
        $previous = null;

        foreach ($messages as $message) {
            $joins = $previous !== null && self::joins($previous, $message);

            if ($joins) {
                $groups[$previous->id] = ['first' => $groups[$previous->id]['first'], 'last' => false];
            }

            $groups[$message->id] = ['first' => ! $joins, 'last' => true];
            $previous = $message;
        }

        return $groups;
    }

    private static function joins(Message $previous, Message $message): bool
    {
        if (! in_array($message->type, self::GROUPABLE, true)
            || $previous->type !== $message->type
            || $previous->sender_name !== $message->sender_name) {
            return false;
        }

        return LocalTime::format($previous->created_at, 'Y-m-d') === LocalTime::format($message->created_at, 'Y-m-d')
            && $previous->created_at->diffInMinutes($message->created_at) <= self::MAX_GAP_MINUTES;
    }
}
