<?php

namespace App\Support\JetSales;

use Illuminate\Support\Str;

/**
 * What a JetSales message becomes in the legacy: the text without the attendant signature,
 * a labelled line for media (no file is imported) and whether the message is left out.
 */
final readonly class LegacyMessageText
{
    public const string SKIP_REACTION = 'reaction';

    public const string SKIP_REVOKED = 'revoked';

    public const string SKIP_EMPTY = 'empty';

    /** The signature the JetSales puts before the text: `*Ingrid - Seu Transfer*:` or `*Ingrid da Seu Transfer*:`. */
    private const string SIGNATURE = '/^\*(\p{L}+) (?:-|da) Seu Transfer\*:?[ \t]*(?:\r?\n)?/u';

    private const array TEXT_TYPES = ['chat', 'text', 'quick_reply', 'template', 'ephemeral', 'edited', ''];

    private const array MEDIA_LABELS = [
        'image' => '[Imagem]',
        'ptt' => '[Áudio]',
        'audio' => '[Áudio]',
        'application' => '[Documento]',
        'file' => '[Documento]',
        'document' => '[Documento]',
        'sticker' => '[Figurinha]',
        'video' => '[Vídeo]',
        'location' => '[Localização]',
        'vcard' => '[Contato]',
        'multi_vcard' => '[Contato]',
        'call' => '[Ligação]',
    ];

    private const string UNKNOWN_MEDIA_LABEL = '[Mídia]';

    /**
     * @param  string  $body  final text to store
     * @param  string|null  $signature  name as it came in the signature ("Cláudio"), when there is one
     * @param  string|null  $skip  why the message is left out (one of the SKIP_* constants), or null
     */
    public function __construct(
        public string $body,
        public ?string $signature,
        public ?string $skip,
    ) {}

    public static function parse(string $body, bool $fromMe, string $mediaType): self
    {
        $signature = null;

        if ($fromMe && preg_match(self::SIGNATURE, $body, $match) === 1) {
            $signature = $match[1];
            $body = substr($body, strlen($match[0]));
        }

        if ($mediaType === 'reaction') {
            return new self($body, $signature, self::SKIP_REACTION);
        }

        if ($mediaType === 'revoke') {
            return new self($body, $signature, self::SKIP_REVOKED);
        }

        if (in_array($mediaType, self::TEXT_TYPES, true)) {
            return new self($body, $signature, trim($body) === '' ? self::SKIP_EMPTY : null);
        }

        $label = self::MEDIA_LABELS[$mediaType] ?? self::UNKNOWN_MEDIA_LABEL;
        $caption = trim($body);

        return new self($caption === '' ? $label : "{$label}\n{$caption}", $signature, null);
    }

    /**
     * Key of a signature name in `config('jetsales.signatures')`: lowercase, no accents.
     */
    public static function signatureKey(string $name): string
    {
        return Str::lower(Str::ascii(trim($name)));
    }
}
