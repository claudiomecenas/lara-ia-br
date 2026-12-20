<?php

namespace App\Support;

use ArrayObject;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * The clock people read. The database and the application run in UTC; whatever is shown on a screen,
 * typed into a date filter or counted "this month" follows the display timezone of the started company
 * (São Paulo when the company chose none, and outside of any company).
 */
class LocalTime
{
    /**
     * Container key of the timezones already read, one per company. The binding is scoped: it lives for one
     * request or one job, and is emptied whenever a company starts, ends or changes its timezone.
     */
    private const string REMEMBERED = 'local-time.timezones';

    public static function timezone(): string
    {
        if (! tenancy()->initialized) {
            return TenantSettings::DEFAULT_DISPLAY_TIMEZONE;
        }

        $remembered = self::remembered();
        $tenant = (string) tenant()?->getTenantKey();

        if (! $remembered->offsetExists($tenant)) {
            $remembered->offsetSet($tenant, TenantSettings::displayTimezone());
        }

        return $remembered->offsetGet($tenant);
    }

    /**
     * Drops the timezones read so far: the next call reads the one of the started company again.
     */
    public static function forgetTimezone(): void
    {
        self::remembered()->exchangeArray([]);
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

    /**
     * @return ArrayObject<string, string>
     */
    private static function remembered(): ArrayObject
    {
        if (! app()->bound(self::REMEMBERED)) {
            app()->scoped(self::REMEMBERED, fn (): ArrayObject => new ArrayObject);
        }

        /** @var ArrayObject<string, string> $remembered */
        $remembered = app(self::REMEMBERED);

        return $remembered;
    }
}
