<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Availability;

/**
 * A time already taken, with the buffers (in minutes) of what takes it.
 */
final readonly class BusyBlock
{
    public function __construct(
        public TimeRange $range,
        public int $bufferBefore = 0,
        public int $bufferAfter = 0,
    ) {
    }
}
