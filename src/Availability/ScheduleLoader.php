<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Availability;

use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Builds the ResourceSchedule input of the calculator from the database and
 * busy providers.
 */
class ScheduleLoader
{
    /**
     * @param iterable<BusyBlockProviderInterface> $providers
     */
    public function __construct(
        private readonly Connection $connection,
        #[AutowireIterator('wem_planning.busy_provider')]
        private readonly iterable $providers,
    ) {
    }

    /**
     * @param list<int> $resourceIds
     *
     * @return list<ResourceSchedule>
     */
    public function load(int $planningId, int $typeId, array $resourceIds, TimeRange $window, int|null $ignoreBookingId = null): array
    {
        $schedules = [];

        foreach ($resourceIds as $resourceId) {
            $sorting = (int) $this->connection->fetchOne('SELECT sorting FROM tl_wem_planning_resource WHERE id = ?', [$resourceId]);

            $hours = [];
            $rows = $this->connection->fetchAllAssociative(
                'SELECT weekday, startTime, endTime FROM tl_wem_planning_hours WHERE pid = ? AND planning IN (0, ?) ORDER BY weekday, startTime',
                [$resourceId, $planningId],
            );

            foreach ($rows as $row) {
                $hours[(int) $row['weekday']][] = [(int) $row['startTime'], (int) $row['endTime']];
            }

            $closures = [];
            $rows = $this->connection->fetchAllAssociative(
                'SELECT start, end FROM tl_wem_planning_closure WHERE planning IN (0, ?) AND resource IN (0, ?) AND start < ? AND end > ?',
                [$planningId, $resourceId, $window->end->getTimestamp(), $window->start->getTimestamp()],
            );

            foreach ($rows as $row) {
                $closures[] = new TimeRange(new \DateTimeImmutable('@'.$row['start']), new \DateTimeImmutable('@'.$row['end']));
            }

            // Widen the window so bookings whose buffers reach into it still count.
            $busyWindow = new TimeRange($window->start->modify('-1 day'), $window->end->modify('+1 day'));
            $busy = [];

            foreach ($this->providers as $provider) {
                array_push($busy, ...$provider->getBusyBlocks($resourceId, $busyWindow, $ignoreBookingId));
            }

            $schedules[] = new ResourceSchedule($resourceId, $sorting, $hours, $closures, $busy);
        }

        return $schedules;
    }
}
