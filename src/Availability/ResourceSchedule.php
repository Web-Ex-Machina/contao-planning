<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Availability;

final readonly class ResourceSchedule
{
    /**
     * @param array<int, list<array{0: int, 1: int}>> $weeklyHours ISO weekday => ranges in minutes from midnight, already filtered to the planning
     * @param list<TimeRange>                         $closures
     * @param list<BusyBlock>                         $busy
     */
    public function __construct(
        public int $resourceId,
        public int $sorting,
        public array $weeklyHours,
        public array $closures,
        public array $busy,
    ) {
    }
}
