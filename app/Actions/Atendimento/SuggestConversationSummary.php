<?php

namespace App\Actions\Atendimento;

use App\Enums\MessageType;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\Ai\ConversationSummarizer;
use App\Services\Ai\SummaryUnavailable;
use App\Support\LocalTime;

class SuggestConversationSummary
{
    public const int TRANSCRIPT_MAX_CHARS = 60000;

    public function __construct(private ConversationSummarizer $summarizer) {}

    /**
     * Ask the model for a closing summary. Null means "no suggestion": the attendant writes it.
     */
    public function handle(Conversation $conversation): ?string
    {
        $transcript = self::transcriptOf($conversation);

        if ($transcript === '') {
            return null;
        }

        try {
            return $this->summarizer->summarize($transcript);
        } catch (SummaryUnavailable) {
            return null;
        }
    }

    /**
     * Customer, attendant, AI and internal notes, with author and time; events left out.
     * Only the tail fits when the conversation is huge.
     */
    public static function transcriptOf(Conversation $conversation): string
    {
        $lines = $conversation->messages()
            ->whereIn('type', [MessageType::Inbound, MessageType::Outbound, MessageType::Ai, MessageType::Note])
            ->orderBy('id')
            ->get()
            ->map(fn (Message $message): ?string => self::line($message))
            ->filter()
            ->implode("\n");

        return mb_strlen($lines) > self::TRANSCRIPT_MAX_CHARS
            ? mb_substr($lines, -self::TRANSCRIPT_MAX_CHARS)
            : $lines;
    }

    private static function line(Message $message): ?string
    {
        $body = trim($message->body);

        if ($body === '') {
            return null;
        }

        $author = match ($message->type) {
            MessageType::Inbound => 'Cliente',
            MessageType::Ai => ($message->sender_name ?? 'IA').' (IA)',
            MessageType::Note => 'Nota interna ('.($message->sender_name ?? 'Equipe').')',
            default => $message->sender_name ?? 'Atendente',
        };

        return sprintf('[%s] %s: %s', LocalTime::format($message->created_at, 'd/m/Y H:i') ?? '', $author, $body);
    }
}
