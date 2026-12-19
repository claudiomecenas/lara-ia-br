<?php

namespace App\Http\Controllers;

use App\Models\Message;
use App\Models\QuickMessage;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serves a quick message image through the app (same origin), so the Chat can show it and the
 * browser can fetch it as a file without S3 CORS.
 */
class QuickMessageImageController extends Controller
{
    public function __invoke(QuickMessage $quickMessage, int $index): StreamedResponse
    {
        Gate::authorize('view', $quickMessage);

        $path = ($quickMessage->images ?? [])[$index] ?? null;
        $disk = Storage::disk(Message::MEDIA_DISK);

        abort_unless(is_string($path) && QuickMessage::isImagePath($path) && $disk->exists($path), 404);

        return $disk->response($path, headers: ['Cache-Control' => 'private, max-age=300']);
    }
}
