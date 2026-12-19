<?php

namespace App\Support;

use App\Enums\InboundStatus;
use App\Models\Conversation;
use App\Models\Message;

/**
 * Outcome of one webhook message: what happened and, when recorded or duplicated, the
 * message and conversation the API answers with, and whether this message opened the conversation.
 */
final readonly class InboundResult
{
    private function __construct(
        public InboundStatus $status,
        public string $wamid,
        public ?Message $message,
        public ?Conversation $conversation,
        public ?string $error,
        public bool $openedConversation = false,
    ) {}

    public static function recorded(string $wamid, Message $message, Conversation $conversation, bool $openedConversation = false): self
    {
        return new self(InboundStatus::Recorded, $wamid, $message, $conversation, null, $openedConversation);
    }

    public static function duplicate(string $wamid, Message $message, Conversation $conversation): self
    {
        return new self(InboundStatus::Duplicate, $wamid, $message, $conversation, null);
    }

    public static function ignored(string $wamid): self
    {
        return new self(InboundStatus::Ignored, $wamid, null, null, null);
    }

    public static function invalid(string $wamid, string $error): self
    {
        return new self(InboundStatus::Invalid, $wamid, null, null, $error);
    }
}
