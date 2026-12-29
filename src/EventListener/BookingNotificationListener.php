<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Terminal42\NotificationCenterBundle\NotificationCenter;
use WEM\PlanningBundle\Booking\Event\BookingChangedEvent;
use WEM\PlanningBundle\Notification\BookingTokens;
use WEM\PlanningBundle\Repository\BookingRepository;
use WEM\PlanningBundle\Repository\PlanningRepository;

/**
 * Sends the planning's notification chosen for each booking event (nc_<event>, 0
 * = none).
 */
#[AsEventListener]
class BookingNotificationListener
{
    public function __construct(
        private readonly BookingRepository $bookings,
        private readonly PlanningRepository $plannings,
        private readonly BookingTokens $tokens,
        private readonly NotificationCenter $notificationCenter,
    ) {
    }

    public function __invoke(BookingChangedEvent $event): void
    {
        $booking = $this->bookings->find($event->bookingId);

        if (null === $booking) {
            return;
        }

        $notificationId = (int) ($this->plannings->find((int) $booking['pid'])['nc_'.$event->event] ?? 0);

        if ($notificationId > 0) {
            $this->notificationCenter->sendNotification($notificationId, $this->tokens->build($booking));
        }
    }
}
