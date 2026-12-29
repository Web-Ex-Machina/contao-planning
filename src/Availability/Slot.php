<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Availability;

final readonly class Slot
{
    public function __construct(
        public int $resourceId,
        public \DateTimeImmutable $start,
        public \DateTimeImmutable $end,
    ) {
    }
}
