<?php

namespace App\Services\Whatsapp;

use App\Enums\MessageKind;

/**
 * Used while the started company has no WhatsApp token: every download fails permanently, so the media job
 * marks the message instead of retrying forever, and nothing is ever sent.
 */
final class UnconfiguredWhatsappCloudApi implements WhatsappCloudApi
{
    public const string MESSAGE = 'WhatsApp não configurado nesta empresa (Configurações → WhatsApp)';

    public function isConfigured(): bool
    {
        return false;
    }

    public function sendText(string $phoneNumberId, string $to, string $body, ?string $replyToWamid = null): string
    {
        throw new WhatsappSendFailed(self::MESSAGE, transient: false);
    }

    public function sendTemplate(string $phoneNumberId, string $to, string $name, string $language, array $bodyParameters = []): string
    {
        throw new WhatsappSendFailed(self::MESSAGE, transient: false);
    }

    public function uploadMedia(string $phoneNumberId, string $bytes, string $mime, string $filename): string
    {
        throw new WhatsappSendFailed(self::MESSAGE, transient: false);
    }

    public function sendMedia(string $phoneNumberId, string $to, MessageKind $kind, string $mediaId, ?string $caption, ?string $filename, ?string $replyToWamid = null): string
    {
        throw new WhatsappSendFailed(self::MESSAGE, transient: false);
    }

    public function downloadMedia(string $mediaId, ?int $maxBytes = null): array
    {
        throw new WhatsappMediaUnavailable(self::MESSAGE, permanent: true);
    }
}
