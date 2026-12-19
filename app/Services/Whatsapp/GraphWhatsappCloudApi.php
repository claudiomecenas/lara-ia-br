<?php

namespace App\Services\Whatsapp;

use App\Enums\MessageKind;
use App\Support\MediaMime;
use App\Support\PhoneNormalizer;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Thin client of Meta's Graph API for the WhatsApp numbers: media download and message sending.
 */
final class GraphWhatsappCloudApi implements WhatsappCloudApi
{
    public function __construct(private string $token, private string $graphVersion) {}

    public function isConfigured(): bool
    {
        return true;
    }

    public function sendText(string $phoneNumberId, string $to, string $body, ?string $replyToWamid = null): string
    {
        return $this->send($phoneNumberId, $to, [
            'type' => 'text',
            'text' => ['preview_url' => true, 'body' => $body],
        ], $replyToWamid);
    }

    public function sendTemplate(string $phoneNumberId, string $to, string $name, string $language, array $bodyParameters = []): string
    {
        $template = ['name' => $name, 'language' => ['code' => $language]];

        if ($bodyParameters !== []) {
            $template['components'] = [[
                'type' => 'body',
                'parameters' => array_map(fn (string $text): array => ['type' => 'text', 'text' => $text], $bodyParameters),
            ]];
        }

        return $this->send($phoneNumberId, $to, ['type' => 'template', 'template' => $template]);
    }

    public function uploadMedia(string $phoneNumberId, string $bytes, string $mime, string $filename): string
    {
        // Repeating an upload is harmless, so any connection failure counts as transient.
        $response = $this->call(
            fn (): Response => Http::withToken($this->token)->acceptJson()->connectTimeout(5)->timeout(30)
                ->attach('file', $bytes, $filename, ['Content-Type' => $mime])
                ->post($this->graphUrl("{$phoneNumberId}/media"), [
                    'messaging_product' => 'whatsapp',
                    'type' => $mime,
                ]),
            safeToRepeat: true,
        );

        $id = $response->json('id');

        if (! is_string($id) || $id === '') {
            throw new WhatsappSendFailed('Resposta da Meta sem o id da mídia', transient: false);
        }

        return $id;
    }

    public function sendMedia(string $phoneNumberId, string $to, MessageKind $kind, string $mediaId, ?string $caption, ?string $filename, ?string $replyToWamid = null): string
    {
        $media = ['id' => $mediaId];

        switch ($kind) {
            case MessageKind::Image:
                $type = 'image';
                break;
            case MessageKind::Document:
                $type = 'document';
                $media['filename'] = $filename;
                break;
            case MessageKind::Audio:
                $type = 'audio';
                $media['voice'] = true;
                $caption = null;
                break;
            default:
                throw new \InvalidArgumentException("Tipo {$kind->value} não pode ser enviado como mídia");
        }

        if ($caption !== null && $caption !== '') {
            $media['caption'] = $caption;
        }

        return $this->send($phoneNumberId, $to, ['type' => $type, $type => $media], $replyToWamid);
    }

    /**
     * @param  array<string, mixed>  $content
     */
    private function send(string $phoneNumberId, string $to, array $content, ?string $replyToWamid = null): string
    {
        $payload = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => PhoneNormalizer::digits($to),
            ...$content,
        ];

        if ($replyToWamid !== null && $replyToWamid !== '') {
            $payload['context'] = ['message_id' => $replyToWamid];
        }

        $response = $this->call(
            fn (): Response => $this->client()->connectTimeout(5)->timeout(15)->post($this->graphUrl("{$phoneNumberId}/messages"), $payload),
        );

        $wamid = $response->json('messages.0.id');

        if (! is_string($wamid) || $wamid === '') {
            throw new WhatsappSendFailed('Resposta da Meta sem o id da mensagem', transient: false, unconfirmed: true);
        }

        return $wamid;
    }

    /**
     * Run a Graph call turning every failure into WhatsappSendFailed.
     *
     * @param  callable(): Response  $call
     */
    private function call(callable $call, bool $safeToRepeat = false): Response
    {
        try {
            $response = $call();
        } catch (ConnectionException $e) {
            // Only a failure to connect proves the message did not leave. Anything after that
            // (the answer timed out, the connection dropped) may have reached Meta.
            $neverReached = $safeToRepeat || preg_match('/cURL error (6|7)\b|Could not resolve|Failed to connect|Connection timed out|Connection refused/i', $e->getMessage()) === 1;

            throw new WhatsappSendFailed($e->getMessage(), transient: $neverReached, previous: $e, unconfirmed: ! $neverReached);
        }

        if ($response->failed()) {
            $status = $response->status();
            $message = $response->json('error.message');
            $code = $response->json('error.code');

            throw new WhatsappSendFailed(
                is_string($message) && $message !== '' ? $message : "HTTP {$status}",
                transient: $status >= 500 || in_array($status, [408, 429], true),
                metaCode: is_numeric($code) ? (int) $code : null,
            );
        }

        return $response;
    }

    public function downloadMedia(string $mediaId, ?int $maxBytes = null): array
    {
        $info = $this->guarded(fn (): Response => $this->client()->get($this->graphUrl($mediaId)));
        $url = $info->json('url');

        if (! is_string($url) || $url === '') {
            throw new WhatsappMediaUnavailable('Resposta da Meta sem o endereço da mídia', permanent: true);
        }

        if ($maxBytes !== null && (int) $info->json('file_size') > $maxBytes) {
            throw new WhatsappMediaUnavailable(WhatsappMediaUnavailable::TOO_BIG, permanent: true);
        }

        // O binário não é JSON: só o token, sem `Accept: application/json`.
        $file = $this->guarded(fn (): Response => Http::withToken($this->token)->timeout(30)->get($url));
        $bytes = $file->body();

        if ($maxBytes !== null && strlen($bytes) > $maxBytes) {
            throw new WhatsappMediaUnavailable(WhatsappMediaUnavailable::TOO_BIG, permanent: true);
        }

        $mime = $info->json('mime_type');

        return [
            'bytes' => $bytes,
            'mime' => MediaMime::normalize(is_string($mime) ? $mime : null) ?? 'application/octet-stream',
        ];
    }

    /**
     * @param  callable(): Response  $call
     */
    private function guarded(callable $call): Response
    {
        try {
            $response = $call();
        } catch (ConnectionException $e) {
            throw new WhatsappMediaUnavailable($e->getMessage(), permanent: false, previous: $e);
        }

        if ($response->failed()) {
            $status = $response->status();
            $permanent = $status >= 400 && $status < 500 && ! in_array($status, [408, 429], true);
            $message = $response->json('error.message');

            throw new WhatsappMediaUnavailable(is_string($message) && $message !== '' ? $message : "HTTP {$status}", $permanent);
        }

        return $response;
    }

    private function client(): PendingRequest
    {
        return Http::withToken($this->token)->timeout(10)->acceptJson();
    }

    private function graphUrl(string $path): string
    {
        return sprintf('https://graph.facebook.com/%s/%s', $this->graphVersion, $path);
    }
}
