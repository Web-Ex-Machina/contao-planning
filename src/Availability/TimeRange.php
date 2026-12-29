<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Availability;

final readonly class TimeRange
{
    public function __construct(
        public \DateTimeImmutable $start,
        public \DateTimeImmutable $end,
    ) {
    }

    public function overlaps(self $other): bool
    {
        return $this->start < $other->end && $other->start < $this->end;
    }
}
