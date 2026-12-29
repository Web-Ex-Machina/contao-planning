<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Availability;

final readonly class BookingTypeRules
{
    public function __construct(
        public int $duration,
        public int $bufferBefore = 0,
        public int $bufferAfter = 0,
    ) {
    }
}
