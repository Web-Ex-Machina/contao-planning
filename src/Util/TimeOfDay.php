<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Util;

/**
 * Converts "HH:MM" to minutes from midnight and back.
 */
final class TimeOfDay
{
    public static function toMinutes(string $value): int
    {
        if (!preg_match('/^(\d{1,2}):(\d{2})$/', trim($value), $m) || (int) $m[2] > 59) {
            throw new \InvalidArgumentException(\sprintf('Invalid time "%s".', $value));
        }

        $minutes = (int) $m[1] * 60 + (int) $m[2];

        if ($minutes > 1440) {
            throw new \InvalidArgumentException(\sprintf('Invalid time "%s".', $value));
        }

        return $minutes;
    }

    public static function fromMinutes(int $minutes): string
    {
        return \sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }
}
