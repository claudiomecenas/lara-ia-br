<?php

namespace App\Services\Whatsapp;

use App\Enums\MessageKind;
use App\Support\TenantSettings;

/**
 * The client bound to the interface: it keeps no token. Every call reads the token of the started company
 * and hands the work to the Graph client built with it, or to the unconfigured one when the company has none.
 * An instance injected into a job or an Action stays right when the worker moves to another company or the
 * token is replaced.
 */
final class TenantWhatsappCloudApi implements WhatsappCloudApi
{
    public function isConfigured(): bool
    {
        return TenantSettings::whatsappToken() !== null;
    }

    public function sendText(string $phoneNumberId, string $to, string $body, ?string $replyToWamid = null): string
    {
        return $this->client()->sendText($phoneNumberId, $to, $body, $replyToWamid);
    }

    public function sendTemplate(string $phoneNumberId, string $to, string $name, string $language, array $bodyParameters = []): string
    {
        return $this->client()->sendTemplate($phoneNumberId, $to, $name, $language, $bodyParameters);
    }

    public function downloadMedia(string $mediaId, ?int $maxBytes = null): array
    {
        return $this->client()->downloadMedia($mediaId, $maxBytes);
    }

    public function uploadMedia(string $phoneNumberId, string $bytes, string $mime, string $filename): string
    {
        return $this->client()->uploadMedia($phoneNumberId, $bytes, $mime, $filename);
    }

    public function sendMedia(string $phoneNumberId, string $to, MessageKind $kind, string $mediaId, ?string $caption, ?string $filename, ?string $replyToWamid = null): string
    {
        return $this->client()->sendMedia($phoneNumberId, $to, $kind, $mediaId, $caption, $filename, $replyToWamid);
    }

    /**
     * The client for this one call, with the token the started company has right now.
     */
    private function client(): WhatsappCloudApi
    {
        $token = TenantSettings::whatsappToken();

        if ($token === null) {
            return new UnconfiguredWhatsappCloudApi;
        }

        return new GraphWhatsappCloudApi($token, (string) config('services.whatsapp.graph_version'));
    }
}
