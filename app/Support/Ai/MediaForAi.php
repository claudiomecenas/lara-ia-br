<?php

namespace App\Support\Ai;

use App\Models\Message;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The file of a message the AI flow may read (CT-07): an image or a PDF of the given conversation, stored in the
 * media folder of the company and within the limits the models take. Everything else is refused with a 4xx, before
 * a single byte is read.
 */
final readonly class MediaForAi
{
    public const int IMAGE_MAX_BYTES = 5 * 1024 * 1024;

    public const int PDF_MAX_BYTES = 10 * 1024 * 1024;

    /** @var array<string, int> */
    private const array MAX_BYTES = [
        'image/jpeg' => self::IMAGE_MAX_BYTES,
        'image/png' => self::IMAGE_MAX_BYTES,
        'image/gif' => self::IMAGE_MAX_BYTES,
        'image/webp' => self::IMAGE_MAX_BYTES,
        'application/pdf' => self::PDF_MAX_BYTES,
    ];

    private function __construct(public string $bytes, public string $mime) {}

    /**
     * @throws HttpException 404 without a file in this conversation, 415 for a type not taken, 413 above the limit
     */
    public static function of(int $conversationId, int $messageId): self
    {
        $message = Message::query()->where('conversation_id', $conversationId)->findOrFail($messageId);
        $path = (string) $message->media_path;

        abort_unless(Message::isMediaPath($path), 404);

        $mime = (string) $message->media_mime;
        $limit = self::MAX_BYTES[$mime] ?? null;

        abort_if($limit === null, 415, 'Tipo de arquivo não aceito: só imagem JPEG, PNG, GIF ou WebP e PDF.');

        $disk = Storage::disk(Message::MEDIA_DISK);

        abort_unless($disk->exists($path), 404);
        abort_if($disk->size($path) > $limit, 413, 'Arquivo acima do limite: 5 MB para imagem e 10 MB para PDF.');

        $bytes = $disk->get($path);

        abort_if($bytes === null, 404);

        return new self($bytes, $mime);
    }
}
