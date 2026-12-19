<?php

namespace App\Support;

use App\Models\Conversation;

/**
 * How many conversations the Bela left without a reply (marked by bela:watch-replies): the number of the red bell.
 * Global, the same for everyone.
 */
class AiReplyFailureCounter
{
    public static function count(): int
    {
        return Conversation::query()->aiReplyFailed()->count();
    }
}
