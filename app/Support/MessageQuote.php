<?php

namespace App\Support;

use App\Enums\MessageKind;
use App\Enums\MessageType;
use App\Models\Message;
use Illuminate\Support\Str;

/**
 * How a quoted message is shown in the snippet above a reply: who wrote it and a one-line excerpt.
 */
class MessageQuote
{
    public const int MAX = 140;

    public static function author(Message $quoted, string $contactName): string
    {
        if ($quoted->type === MessageType::Inbound) {
            return $contactName;
        }

        return $quoted->sender_name ?? 'Equipe';
    }

    /**
     * 'lead', 'team' or 'ai'.
     */
    public static function role(Message $quoted): string
    {
        return match ($quoted->type) {
            MessageType::Inbound => 'lead',
            MessageType::Ai => 'ai',
            default => 'team',
        };
    }

    public static function excerpt(Message $quoted): string
    {
        $body = Str::squish($quoted->body);

        $text = match ($quoted->kind) {
            MessageKind::Image => self::labelled('Imagem', self::caption($quoted)),
            MessageKind::Audio => self::labelled('Áudio', $quoted->transcriptionStatus() === Message::TRANSCRIPTION_DONE ? $body : null),
            MessageKind::Document => self::labelled('Documento', self::filename($quoted)),
            MessageKind::Contacts => Str::squish(Str::before($quoted->body, "\n")),
            default => $body,
        };

        return Str::limit($text, self::MAX, '…', preserveWords: false);
    }

    private static function labelled(string $label, ?string $detail): string
    {
        return $detail === null || $detail === '' ? $label : $label.': '.$detail;
    }

    private static function caption(Message $quoted): ?string
    {
        $caption = $quoted->meta['caption'] ?? null;

        return is_string($caption) ? Str::squish($caption) : null;
    }

    private static function filename(Message $quoted): string
    {
        $filename = $quoted->meta['filename'] ?? null;

        return Str::squish(is_string($filename) && $filename !== '' ? $filename : $quoted->body);
    }
}
