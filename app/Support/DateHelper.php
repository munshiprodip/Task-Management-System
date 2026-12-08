<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class DateHelper
{
    public static function displayTimezone(): string
    {
        return (string) config('tms.display_timezone', 'Asia/Dhaka');
    }

    public static function toLocal(?CarbonInterface $dt): ?CarbonImmutable
    {
        if (! $dt) {
            return null;
        }

        return CarbonImmutable::instance($dt)->setTimezone(self::displayTimezone());
    }

    public static function formatLocal(?CarbonInterface $dt, string $format = 'd M Y, h:i A'): string
    {
        $local = self::toLocal($dt);

        return $local ? $local->format($format) : '—';
    }

    public static function formatLocalDate(?CarbonInterface $dt, string $format = 'd M Y'): string
    {
        $local = self::toLocal($dt);

        return $local ? $local->format($format) : '—';
    }

    public static function localToUtc(string $localDateTime): CarbonImmutable
    {
        return CarbonImmutable::parse($localDateTime, self::displayTimezone())->setTimezone('UTC');
    }

    public static function localStartOfDayUtc(string $localDate): CarbonImmutable
    {
        return CarbonImmutable::parse($localDate, self::displayTimezone())
            ->startOfDay()
            ->setTimezone('UTC');
    }

    public static function localEndOfDayUtc(string $localDate): CarbonImmutable
    {
        return CarbonImmutable::parse($localDate, self::displayTimezone())
            ->endOfDay()
            ->setTimezone('UTC');
    }
}
