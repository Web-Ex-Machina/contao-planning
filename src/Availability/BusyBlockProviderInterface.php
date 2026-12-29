<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Availability;

/**
 * Source of busy time for a resource (bookings now, synced calendars later).
 */
interface BusyBlockProviderInterface
{
    /**
     * @return list<BusyBlock>
     */
    public function getBusyBlocks(int $resourceId, TimeRange $window, int|null $ignoreBookingId = null): array;
}
