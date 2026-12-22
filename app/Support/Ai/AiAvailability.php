<?php

namespace App\Support\Ai;

use App\Enums\AiStopReason;

/**
 * Whether the AI of the company answers real leads now. While it is stopped, new conversations go straight to the
 * team, the n8n is not called for a reply and no conversation enters the stage of the AI. The simulator does not
 * ask here: it works with the AI off, to test before turning it on.
 */
final class AiAvailability
{
    /**
     * Why the AI is stopped, or null while it answers.
     */
    public static function stopReason(): ?AiStopReason
    {
        return AiSettings::current()->enabled ? null : AiStopReason::Disabled;
    }

    public static function isStopped(): bool
    {
        return self::stopReason() !== null;
    }
}
