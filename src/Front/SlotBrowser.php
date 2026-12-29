<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Front;

use WEM\PlanningBundle\Availability\AvailabilityCalculator;
use WEM\PlanningBundle\Availability\ScheduleLoader;
use WEM\PlanningBundle\Availability\Slot;
use WEM\PlanningBundle\Availability\TimeRange;
use WEM\PlanningBundle\Repository\PlanningRepository;
use WEM\PlanningBundle\Util\TimeZoneProvider;

/**
 * Week and day views of free slots, shared by the booking and manage elements.
 * Links keep $baseQuery and add week/day/slot.
 */
class SlotBrowser
{
    public function __construct(
        private readonly PlanningRepository $plannings,
        private readonly ScheduleLoader $scheduleLoader,
        private readonly AvailabilityCalculator $calculator,
        private readonly TimeZoneProvider $timeZone,
    ) {
    }

    /**
     * @param list<int>             $resourceIds
     * @param array<string, string> $baseQuery
     *
     * @return array{days: list<array{date: string, weekday: int, slots: int, url: string|null}>, prevUrl: string|null, nextUrl: string|null}
     */
    public function week(int $planningId, int $typeId, array $resourceIds, string|null $week, \DateTimeImmutable $now, array $baseQuery, int|null $ignoreBookingId = null): array
    {
        $local = $now->setTimezone($this->timeZone->get());
        $currentWeek = $local->setISODate((int) $local->format('o'), (int) $local->format('W'))->setTime(0, 0);
        $start = $currentWeek;

        if (null !== $week) {
            [$year, $number] = explode('-W', $week);
            $start = max($currentWeek, $local->setISODate((int) $year, (int) $number)->setTime(0, 0));
        }

        $end = $start->modify('+7 days');
        $limit = $now->getTimestamp() + $this->plannings->getRules($planningId, $this->timeZone->get())->maxAheadDays * 86400;
        $times = [];

        foreach ($this->slots($planningId, $typeId, $resourceIds, $start, $end, $now, $ignoreBookingId) as $slot) {
            $times[$slot->start->format('Y-m-d')][$slot->start->format('H:i')] = true;
        }

        $days = [];

        for ($day = $start; $day < $end; $day = $day->modify('+1 day')) {
            $date = $day->format('Y-m-d');
            $count = \count($times[$date] ?? []);
            $days[] = ['date' => $date, 'weekday' => (int) $day->format('N'), 'slots' => $count, 'url' => $count > 0 ? self::url($baseQuery + ['day' => $date]) : null];
        }

        return [
            'days' => $days,
            'prevUrl' => $start > $currentWeek ? self::url($baseQuery + ['week' => $start->modify('-7 days')->format('o-\WW')]) : null,
            'nextUrl' => $end->getTimestamp() <= $limit ? self::url($baseQuery + ['week' => $end->format('o-\WW')]) : null,
        ];
    }

    /**
     * Free times of one day, each once even with several resources.
     *
     * @param list<int>             $resourceIds
     * @param array<string, string> $baseQuery   should already hold "day"
     *
     * @return list<array{time: string, url: string}>
     */
    public function day(int $planningId, int $typeId, array $resourceIds, string $day, \DateTimeImmutable $now, array $baseQuery, int|null $ignoreBookingId = null): array
    {
        $start = $this->date($day);
        $slots = [];

        foreach ($this->slots($planningId, $typeId, $resourceIds, $start, $start->modify('+1 day'), $now, $ignoreBookingId) as $slot) {
            $time = $slot->start->format('H:i');
            $slots[$time] ??= ['time' => $time, 'url' => self::url($baseQuery + ['slot' => $slot->start->format('Y-m-d\TH:i')])];
        }

        return array_values($slots);
    }

    /**
     * @param list<int> $resourceIds
     */
    public function isOffered(int $planningId, int $typeId, array $resourceIds, \DateTimeImmutable $start, \DateTimeImmutable $now, int|null $ignoreBookingId = null): bool
    {
        foreach ($this->slots($planningId, $typeId, $resourceIds, $start, $start->modify('+1 second'), $now, $ignoreBookingId) as $slot) {
            if ($slot->start->getTimestamp() === $start->getTimestamp()) {
                return true;
            }
        }

        return false;
    }

    /**
     * "Y-m-d\TH:i" in the site time zone, or null.
     */
    public function parseSlot(string|null $slot): \DateTimeImmutable|null
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', (string) $slot, $this->timeZone->get());

        return $date && $date->format('Y-m-d\TH:i') === $slot ? $date : null;
    }

    public function date(string $day): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromFormat('!Y-m-d', $day, $this->timeZone->get()) ?: throw new \InvalidArgumentException('Invalid day.');
    }

    /**
     * @param array<string, string> $query
     */
    public static function url(array $query): string
    {
        return '?'.http_build_query($query);
    }

    /**
     * @param list<int> $resourceIds
     *
     * @return list<Slot>
     */
    private function slots(int $planningId, int $typeId, array $resourceIds, \DateTimeImmutable $from, \DateTimeImmutable $to, \DateTimeImmutable $now, int|null $ignoreBookingId): array
    {
        return $this->calculator->compute(
            $this->plannings->getRules($planningId, $this->timeZone->get()),
            $this->plannings->getTypeRules($typeId),
            $this->scheduleLoader->load($planningId, $typeId, $resourceIds, new TimeRange($from, $to), $ignoreBookingId),
            $from,
            $to,
            $now,
        );
    }
}
