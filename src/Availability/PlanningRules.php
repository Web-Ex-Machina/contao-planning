<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Availability;

final readonly class PlanningRules
{
    public function __construct(
        public int $planningId,
        public int $slotStep,
        public int $minNoticeHours,
        public int $maxAheadDays,
        public \DateTimeZone $timeZone,
    ) {
    }
}
