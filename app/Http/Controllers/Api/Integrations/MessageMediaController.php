<?php

namespace App\Http\Controllers\Api\Integrations;

use App\Http\Controllers\Controller;
use App\Support\Ai\MediaForAi;
use Illuminate\Http\Response;

/**
 * Hands the AI flow the image or PDF of a message, so it needs no token of Meta. The route takes only the access
 * key, which the middleware already bound to the conversation of the address.
 */
class MessageMediaController extends Controller
{
    public function __invoke(int $conversation, int $message): Response
    {
        $media = MediaForAi::of($conversation, $message);

        return response($media->bytes, 200, [
            'Content-Type' => $media->mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
