<?php

namespace App\Services\Whatsapp;

use App\Enums\MessageKind;

interface WhatsappCloudApi
{
    /**
     * Whether there is a token: without one nothing is sent and the panel says so.
     */
    public function isConfigured(): bool;

    /**
     * Send free text (only valid inside the 24h window) by one of the company numbers, optionally
     * quoting a message by its wamid.
     *
     * @return string the id Meta gave the message (wamid)
     *
     * @throws WhatsappSendFailed
     */
    public function sendText(string $phoneNumberId, string $to, string $body, ?string $replyToWamid = null): string;

    /**
     * Send an approved template, with the values of its body variables in order.
     *
     * @param  list<string>  $bodyParameters
     * @return string the id Meta gave the message (wamid)
     *
     * @throws WhatsappSendFailed
     */
    public function sendTemplate(string $phoneNumberId, string $to, string $name, string $language, array $bodyParameters = []): string;

    /**
     * Download a media file the lead sent, by the id Meta put in the webhook.
     *
     * @return array{bytes: string, mime: string}
     *
     * @throws WhatsappMediaUnavailable
     */
    public function downloadMedia(string $mediaId, ?int $maxBytes = null): array;

    /**
     * Upload a file to Meta for one of the company numbers.
     *
     * @return string the media id Meta gave the file
     *
     * @throws WhatsappSendFailed
     */
    public function uploadMedia(string $phoneNumberId, string $bytes, string $mime, string $filename): string;

    /**
     * Send an uploaded file: image or document (with optional caption) or a voice note.
     *
     * @return string the id Meta gave the message (wamid)
     *
     * @throws WhatsappSendFailed
     * @throws \InvalidArgumentException when the kind is not image, document or audio
     */
    public function sendMedia(string $phoneNumberId, string $to, MessageKind $kind, string $mediaId, ?string $caption, ?string $filename, ?string $replyToWamid = null): string;
}
