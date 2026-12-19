<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * The clock people read. The database and the application run in UTC; whatever is shown on a screen,
 * typed into a date filter or counted "this month" follows the display timezone (São Paulo).
 */
class LocalTime
{
    public static function timezone(): string
    {
        return (string) config('app.display_timezone', 'America/Sao_Paulo');
    }

    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(self::timezone());
    }

    public static function of(CarbonInterface $at): CarbonImmutable
    {
        return $at->toImmutable()->setTimezone(self::timezone());
    }

    public static function format(?CarbonInterface $at, string $format): ?string
    {
        return $at === null ? null : self::of($at)->format($format);
    }

    /**
     * The UTC instant a local calendar day ("2026-11-10") starts at, ready to compare with a stored column.
     */
    public static function dayStart(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date, self::timezone())->startOfDay()->utc();
    }

    /**
     * The last second of a local calendar day, in UTC.
     */
    public static function dayEnd(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date, self::timezone())->endOfDay()->startOfSecond()->utc();
    }
}
