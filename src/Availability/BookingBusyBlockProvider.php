<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Availability;

use WEM\PlanningBundle\Repository\BookingRepository;

class BookingBusyBlockProvider implements BusyBlockProviderInterface
{
    public function __construct(private readonly BookingRepository $bookings)
    {
    }

    public function getBusyBlocks(int $resourceId, TimeRange $window, int|null $ignoreBookingId = null): array
    {
        $blocks = [];

        foreach ($this->bookings->findBlocking($resourceId, $window->start->getTimestamp(), $window->end->getTimestamp(), $ignoreBookingId) as $row) {
            $blocks[] = new BusyBlock(
                new TimeRange(new \DateTimeImmutable('@'.$row['start']), new \DateTimeImmutable('@'.$row['end'])),
                (int) $row['bufferBefore'],
                (int) $row['bufferAfter'],
            );
        }

        return $blocks;
    }
}
