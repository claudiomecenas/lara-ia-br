<?php

namespace App\Support;

use App\Enums\MessageKind;
use App\Models\Message;

/**
 * One item of `messages[]` from a Meta webhook, already interpreted: what kind of message it
 * is, the text the team will read, and what must be downloaded. No database access here.
 */
final readonly class InboundWhatsappMessage
{
    public const string TRANSCRIBING = 'Transcrevendo…';

    /**
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public string $wamid,
        public string $waId,
        public ?string $profileName,
        public string $type,
        public ?MessageKind $kind,
        public string $body,
        public ?string $mediaId,
        public ?string $mime,
        public array $meta,
        public ?string $replyToWamid = null,
    ) {}

    /**
     * @param  array<string, mixed>  $message  one item of `value.messages`
     * @param  list<array<string, mixed>>  $contacts  `value.contacts`
     */
    public static function fromMeta(array $message, array $contacts): self
    {
        $type = self::string($message, 'type') ?? 'unknown';
        $waId = self::string($message, 'from') ?? '';
        $payload = is_array($message[$type] ?? null) ? $message[$type] : [];
        $mediaId = self::string($payload, 'id');
        $mime = MediaMime::normalize(self::string($payload, 'mime_type'));

        [$kind, $body, $meta] = match ($type) {
            'text' => [MessageKind::Text, self::string($payload, 'body') ?? '', []],
            // The client tapped a quick-reply button of a template the team sent.
            'button' => [MessageKind::Text, self::string($payload, 'text') ?? self::string($payload, 'payload') ?? '[Botão]', ['button' => true]],
            'audio' => [MessageKind::Audio, self::TRANSCRIBING, ['media_id' => $mediaId, 'mime' => $mime, 'transcription' => Message::TRANSCRIPTION_PENDING]],
            'image' => [MessageKind::Image, self::string($payload, 'caption') ?? '[Imagem]', ['media_id' => $mediaId, 'mime' => $mime, 'caption' => self::string($payload, 'caption')]],
            'document' => [
                MessageKind::Document,
                self::string($payload, 'caption') ?? self::string($payload, 'filename') ?? '[Documento]',
                ['media_id' => $mediaId, 'mime' => $mime, 'filename' => self::string($payload, 'filename')],
            ],
            'sticker' => [MessageKind::Sticker, '[Figurinha]', ['media_id' => $mediaId]],
            'location' => [MessageKind::Location, self::locationBody($payload), ['latitude' => $payload['latitude'] ?? null, 'longitude' => $payload['longitude'] ?? null]],
            'contacts' => self::sharedContacts($message['contacts'] ?? null),
            'reaction' => [null, '', []],
            default => [MessageKind::Unsupported, "[Mensagem não suportada: {$type}]", ['type' => $type]],
        };

        return new self(
            wamid: self::string($message, 'id') ?? '',
            waId: $waId,
            profileName: self::profileName($contacts, $waId),
            type: $type,
            kind: $kind,
            body: $body,
            mediaId: $mediaId,
            mime: $mime,
            meta: $meta,
            replyToWamid: is_array($message['context'] ?? null) ? self::string($message['context'], 'id') : null,
        );
    }

    public function isReaction(): bool
    {
        return $this->kind === null;
    }

    public function downloadsMedia(): bool
    {
        return $this->kind?->downloadsMedia() ?? false;
    }

    /**
     * `contacts` is a list on the message item, not an object like the other payloads.
     *
     * @return array{MessageKind, string, array<string, mixed>}
     */
    private static function sharedContacts(mixed $raw): array
    {
        $contacts = SharedContacts::fromMeta($raw);

        return [MessageKind::Contacts, SharedContacts::body($contacts), ['contacts' => $contacts]];
    }

    /**
     * @param  list<array<string, mixed>>  $contacts
     */
    private static function profileName(array $contacts, string $waId): ?string
    {
        foreach ($contacts as $contact) {
            if (self::string($contact, 'wa_id') !== $waId) {
                continue;
            }

            $profile = is_array($contact['profile'] ?? null) ? $contact['profile'] : [];

            return self::string($profile, 'name');
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $location
     */
    private static function locationBody(array $location): string
    {
        $label = implode(', ', array_filter([self::string($location, 'name'), self::string($location, 'address')]));
        $coordinates = sprintf('(%s, %s)', self::scalar($location, 'latitude'), self::scalar($location, 'longitude'));

        return 'Localização: '.($label === '' ? $coordinates : "{$label} {$coordinates}");
    }

    /**
     * Trimmed, non-empty string at the key, or null.
     *
     * @param  array<string, mixed>  $source
     */
    private static function string(array $source, string $key): ?string
    {
        $value = $source[$key] ?? null;

        if (! is_scalar($value)) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * @param  array<string, mixed>  $source
     */
    private static function scalar(array $source, string $key): string
    {
        $value = $source[$key] ?? null;

        return is_scalar($value) ? (string) $value : '';
    }
}
