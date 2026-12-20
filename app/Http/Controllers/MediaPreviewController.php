<?php

namespace App\Http\Controllers;

use App\Enums\MessageKind;
use App\Models\Message;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serves a message's PDF through the app (same origin), so the browser can read its bytes to draw
 * the thumbnail without S3 CORS. `media.show` keeps redirecting to the presigned URL for opening.
 * Only a path inside the folder of the message files is looked up on the disk: one that climbs out
 * of it is a 404 before the disk is asked.
 */
class MediaPreviewController extends Controller
{
    public function __invoke(Message $message): StreamedResponse
    {
        $path = $message->media_path;
        $disk = Storage::disk(Message::MEDIA_DISK);

        abort_unless(
            $message->hasMedia()
                && is_string($path)
                && Message::isMediaPath($path)
                && $message->kind === MessageKind::Document
                && $message->media_mime === 'application/pdf'
                && $disk->exists($path),
            404,
        );

        return $disk->response($path, headers: [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }
}
