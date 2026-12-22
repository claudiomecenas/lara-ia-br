<?php

namespace App\Support\Ai;

/**
 * How many AI messages the company used in the month against its cap. The percentage is rounded down, so 100 only
 * shows once the cap is reached, and passes 100 when replies already on their way were recorded after it.
 */
final readonly class AiUsageSnapshot
{
    public const int WARNING_PERCENT = 80;

    public int $percent;

    public function __construct(public int $messages, public int $cap)
    {
        $this->percent = $cap > 0 ? intdiv($messages * 100, $cap) : 100;
    }

    public function isWarning(): bool
    {
        return $this->percent >= self::WARNING_PERCENT;
    }

    public function isAtCap(): bool
    {
        return $this->messages >= $this->cap;
    }
}
