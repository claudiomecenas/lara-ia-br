<?php

namespace App\Http\Controllers;

use App\Models\Message;
use Illuminate\Http\RedirectResponse;

/**
 * Stable address for a message's stored file: the Chat points at this route, which redirects to a
 * fresh presigned S3 URL. Rendering the presigned URL directly would change it on every poll and
 * restart the audio player / reload the image.
 */
class MediaController extends Controller
{
    public function __invoke(Message $message): RedirectResponse
    {
        abort_if(! $message->hasMedia(), 404);

        return redirect()->away((string) $message->mediaUrl());
    }
}
