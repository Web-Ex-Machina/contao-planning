<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Booking\Event;

/**
 * Dispatched after commit. $event:
 * booked|confirmed|refused|moved|cancelled|expired|reminder.
 */
final readonly class BookingChangedEvent
{
    public function __construct(
        public int $bookingId,
        public string $event,
    ) {
    }
}
