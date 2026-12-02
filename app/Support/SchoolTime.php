<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * THE ONLY way to turn an instant into text for people.
 *
 * Instants are stored in UTC (TIMESTAMPTZ). For display they are converted to the time zone of
 * the current school (CurrentSchool), falling back to config('app.display_timezone').
 * Formatting a date anywhere else (->format() in a view, date() in a controller) is not allowed:
 * see docs/ARCHITECTURE.md, "Displaying dates and money".
 */
final class SchoolTime
{
    public const DATETIME_FORMAT = 'd/m/Y H:i';

    public const DATE_FORMAT = 'd/m/Y';

    /** IANA time zone used for display. */
    public static function timezone(): string
    {
        return app(CurrentSchool::class)->get()?->timezone ?? config('app.display_timezone');
    }

    /** The instant expressed in the school's time zone. Strings without offset are read as UTC. */
    public static function toSchoolTime(DateTimeInterface|string $instant): CarbonImmutable
    {
        $parsed = $instant instanceof DateTimeInterface
            ? CarbonImmutable::instance($instant)
            : CarbonImmutable::parse($instant, 'UTC');

        return $parsed->setTimezone(self::timezone());
    }

    /** "d/m/Y H:i" in the school's time zone. Empty string for null. */
    public static function format(DateTimeInterface|string|null $instant, string $format = self::DATETIME_FORMAT): string
    {
        return $instant === null ? '' : self::toSchoolTime($instant)->format($format);
    }

    /**
     * A calendar date (DATE column, e.g. consumed_on). It is not an instant, so there is no time
     * zone conversion: 2026-12-01 is shown as 01/12/2026 everywhere.
     */
    public static function formatDate(DateTimeInterface|string|null $date): string
    {
        if ($date === null) {
            return '';
        }
        $value = $date instanceof DateTimeInterface ? $date->format('Y-m-d') : substr($date, 0, 10);

        return CarbonImmutable::createFromFormat('!Y-m-d', $value)->format(self::DATE_FORMAT);
    }

    /** Today's calendar date in the school's time zone. */
    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now(self::timezone())->startOfDay();
    }
}
