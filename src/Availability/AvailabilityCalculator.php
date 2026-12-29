<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Availability;

/**
 * Builds free slots from opening hours, closures and busy blocks. No I/O.
 */
class AvailabilityCalculator
{
    /**
     * @param list<ResourceSchedule> $schedules
     *
     * @return list<Slot>
     */
    public function compute(PlanningRules $rules, BookingTypeRules $type, array $schedules, \DateTimeImmutable $from, \DateTimeImmutable $to, \DateTimeImmutable $now): array
    {
        $tz = $rules->timeZone;
        $earliest = $now->getTimestamp() + $rules->minNoticeHours * 3600;
        $latest = $now->getTimestamp() + $rules->maxAheadDays * 86400;
        $sorting = [];
        $slots = [];

        foreach ($schedules as $schedule) {
            $sorting[$schedule->resourceId] = $schedule->sorting;
            $seen = [];

            $day = $from->setTimezone($tz)->setTime(0, 0);
            $lastDay = $to->setTimezone($tz)->setTime(0, 0);

            for (; $day <= $lastDay; $day = $day->modify('+1 day')) {
                foreach ($schedule->weeklyHours[(int) $day->format('N')] ?? [] as [$open, $close]) {
                    $rangeEnd = $this->atMinutes($day, $close)->getTimestamp();
                    $start = $this->atMinutes($day, $open)->getTimestamp();

                    // Step on the absolute timeline so DST days keep real durations.
                    for (; $start + $type->duration * 60 <= $rangeEnd; $start += $rules->slotStep * 60) {
                        if ($start < $from->getTimestamp() || $start >= $to->getTimestamp() || $start < $earliest || $start > $latest) {
                            continue;
                        }

                        $slot = new Slot(
                            $schedule->resourceId,
                            (new \DateTimeImmutable('@'.$start))->setTimezone($tz),
                            (new \DateTimeImmutable('@'.($start + $type->duration * 60)))->setTimezone($tz),
                        );

                        // On fall-back days the same wall-clock time exists twice: offer it once.
                        $wallClock = $slot->start->format('Y-m-d H:i');

                        if (isset($seen[$wallClock]) || !$this->isFree($slot, $type, $schedule)) {
                            continue;
                        }

                        $seen[$wallClock] = true;
                        $slots[] = $slot;
                    }
                }
            }
        }

        usort(
            $slots,
            static fn (Slot $a, Slot $b): int => [$a->start->getTimestamp(), $sorting[$a->resourceId]] <=> [$b->start->getTimestamp(), $sorting[$b->resourceId]],
        );

        return $slots;
    }

    /**
     * @param list<ResourceSchedule> $schedules
     */
    public function isAvailable(PlanningRules $rules, BookingTypeRules $type, array $schedules, \DateTimeImmutable $now, int $resourceId, \DateTimeImmutable $start): bool
    {
        $schedules = array_values(array_filter($schedules, static fn (ResourceSchedule $s): bool => $s->resourceId === $resourceId));
        $slots = $this->compute($rules, $type, $schedules, $start, $start->modify('+1 second'), $now);

        foreach ($slots as $slot) {
            if ($slot->start->getTimestamp() === $start->getTimestamp()) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<Slot> $slots sorted as returned by compute()
     */
    public function firstFreeResource(array $slots, \DateTimeImmutable $start): int|null
    {
        foreach ($slots as $slot) {
            if ($slot->start->getTimestamp() === $start->getTimestamp()) {
                return $slot->resourceId;
            }
        }

        return null;
    }

    private function isFree(Slot $slot, BookingTypeRules $type, ResourceSchedule $schedule): bool
    {
        $range = new TimeRange($slot->start, $slot->end);

        foreach ($schedule->closures as $closure) {
            if ($range->overlaps($closure)) {
                return false;
            }
        }

        $start = $slot->start->getTimestamp();
        $end = $slot->end->getTimestamp();

        // The gap between two bookings is the larger of the two buffers, not their sum.
        foreach ($schedule->busy as $busy) {
            $gapBefore = max($busy->bufferAfter, $type->bufferBefore) * 60;
            $gapAfter = max($type->bufferAfter, $busy->bufferBefore) * 60;

            if ($start < $busy->range->end->getTimestamp() + $gapBefore && $end + $gapAfter > $busy->range->start->getTimestamp()) {
                return false;
            }
        }

        return true;
    }

    private function atMinutes(\DateTimeImmutable $day, int $minutes): \DateTimeImmutable
    {
        return $day->setTime(intdiv($minutes, 60), $minutes % 60);
    }
}
