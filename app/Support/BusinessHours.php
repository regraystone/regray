<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Regray's business hours: every day, Monday to Sunday, from 10:00 AM until
 * 6:00 PM in the studio's zone (app.timezone). 6:00 PM itself is closed.
 * The same hours as a visit's bookable window (BookingFieldRules).
 */
final class BusinessHours
{
    public const OPEN_HOUR = 10;

    public const CLOSE_HOUR = 18;

    public static function isOpen(CarbonInterface $at): bool
    {
        $hour = self::local($at)->hour;

        return $hour >= self::OPEN_HOUR && $hour < self::CLOSE_HOUR;
    }

    /**
     * When the closed stretch `$at` falls in began: the last closing time at
     * or before it. Only meaningful while closed.
     */
    public static function closedSince(CarbonInterface $at): CarbonImmutable
    {
        $local = self::local($at);
        $closing = $local->setTime(self::CLOSE_HOUR, 0);

        return $local->hour >= self::CLOSE_HOUR ? $closing : $closing->subDay();
    }

    private static function local(CarbonInterface $at): CarbonImmutable
    {
        return CarbonImmutable::instance($at)->setTimezone(config('app.timezone'));
    }
}
