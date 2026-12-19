<?php

namespace App\Support;

use App\Actions\Atendimento\SendAgentMedia;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Message;
use App\Models\QuickMessage;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Images of a quick message, already cropped in the form, reduced before they reach S3: the
 * original never gets there. Same compressor as the lead's photos and the team's attachments,
 * so the stored file is always a JPEG with the longest side up to 1024 px and without EXIF.
 */
final class QuickMessageImages
{
    public const string TOO_LARGE = 'Foto muito grande. Envie uma foto de até 40 megapixels';

    public const string NOT_RECOGNIZED = 'Imagem não reconhecida';

    /** Reads only the header: a huge picture is refused before GD decodes it. */
    public static function tooLarge(string $binary): bool
    {
        $dimensions = @getimagesizefromstring($binary);

        return $dimensions !== false && $dimensions[0] * $dimensions[1] > SendAgentMedia::MAX_IMAGE_PIXELS;
    }

    /**
     * @return string the path on the media disk, under QuickMessage::IMAGE_DIRECTORY
     *
     * @throws ConversationActionNotAllowed when the picture is too large or not an image
     */
    public static function store(string $binary): string
    {
        if (self::tooLarge($binary)) {
            throw new ConversationActionNotAllowed(self::TOO_LARGE);
        }

        try {
            $compressed = app(ImageCompressor::class)->compress($binary);
        } catch (RuntimeException) {
            throw new ConversationActionNotAllowed(self::NOT_RECOGNIZED);
        }

        $path = QuickMessage::IMAGE_DIRECTORY.'/'.Str::uuid().'.jpg';

        if (! Storage::disk(Message::MEDIA_DISK)->put($path, $compressed['binary'])) {
            throw new ConversationActionNotAllowed('Não foi possível guardar a imagem; tente de novo');
        }

        return $path;
    }
}
