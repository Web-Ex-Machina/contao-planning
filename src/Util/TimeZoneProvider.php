<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Util;

use Contao\Config;

/**
 * Site time zone: Contao setting, else PHP default.
 */
class TimeZoneProvider
{
    public function __construct(private readonly string|null $timeZone = null)
    {
    }

    public function get(): \DateTimeZone
    {
        return new \DateTimeZone($this->timeZone ?? ((string) Config::get('timeZone') ?: date_default_timezone_get()));
    }
}
