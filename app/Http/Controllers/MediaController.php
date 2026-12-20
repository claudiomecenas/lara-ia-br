<?php

namespace App\Http\Controllers;

use App\Models\Message;
use Illuminate\Http\RedirectResponse;

/**
 * Stable address for a message's stored file: the Chat points at this route, which redirects to a
 * fresh presigned S3 URL. Rendering the presigned URL directly would change it on every poll and
 * restart the audio player / reload the image. An address is only handed out for a path inside the
 * folder of the message files: the disk already keeps each company under its own root, and a path that
 * tries to leave it is a 404.
 */
class MediaController extends Controller
{
    public function __invoke(Message $message): RedirectResponse
    {
        abort_unless($message->hasMedia() && Message::isMediaPath((string) $message->media_path), 404);

        return redirect()->away((string) $message->mediaUrl());
    }
}
