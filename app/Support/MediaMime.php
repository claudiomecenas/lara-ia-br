<?php

namespace App\Support;

/**
 * Mime types the way Meta sends them (`audio/ogg; codecs=opus`) reduced to what we store and
 * what the transcription providers accept, plus the file extension used on S3.
 */
final class MediaMime
{
    /** @var array<string, string> */
    private const array ALIASES = ['audio/x-m4a' => 'audio/m4a'];

    /** @var array<string, string> */
    private const array EXTENSIONS = [
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'audio/ogg' => 'ogg',
        'audio/opus' => 'ogg',
        'audio/mp4' => 'm4a',
        'audio/m4a' => 'm4a',
        'audio/aac' => 'aac',
        'audio/mpeg' => 'mp3',
        'audio/amr' => 'amr',
    ];

    public static function normalize(?string $mime): ?string
    {
        $base = strtolower(trim(explode(';', (string) $mime, 2)[0]));

        if ($base === '') {
            return null;
        }

        return self::ALIASES[$base] ?? $base;
    }

    public static function extension(string $mime): string
    {
        return self::EXTENSIONS[$mime] ?? 'bin';
    }
}
