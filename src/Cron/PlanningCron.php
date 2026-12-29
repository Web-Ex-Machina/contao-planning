<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Cron;

use Contao\CoreBundle\DependencyInjection\Attribute\AsCronJob;
use Psr\EventDispatcher\EventDispatcherInterface;
use WEM\PlanningBundle\Booking\BookingService;
use WEM\PlanningBundle\Booking\Event\BookingChangedEvent;
use WEM\PlanningBundle\Booking\Exception\TransitionNotAllowedException;
use WEM\PlanningBundle\Repository\BookingRepository;

/**
 * Sends due reminders and expires pending bookings.
 */
#[AsCronJob('hourly')]
class PlanningCron
{
    public function __construct(
        private readonly BookingRepository $bookings,
        private readonly BookingService $bookingService,
        private readonly EventDispatcherInterface $dispatcher,
    ) {
    }

    public function __invoke(): void
    {
        $this->run(new \DateTimeImmutable());
    }

    /**
     * @return array{reminders: int, expired: int}
     */
    public function run(\DateTimeImmutable $now): array
    {
        $reminders = 0;
        $expired = 0;

        foreach ($this->bookings->findDueReminders($now->getTimestamp()) as $booking) {
            // Mark first so a failing mail never sends the reminder twice.
            $this->bookings->update((int) $booking['id'], ['reminderSentAt' => $now->getTimestamp()]);
            $this->dispatcher->dispatch(new BookingChangedEvent((int) $booking['id'], 'reminder'));
            ++$reminders;
        }

        foreach ($this->bookings->findToExpire($now->getTimestamp()) as $booking) {
            try {
                $this->bookingService->expire((int) $booking['id'], $now);
                ++$expired;
            } catch (TransitionNotAllowedException) {
                // Changed meanwhile.
            }
        }

        return ['reminders' => $reminders, 'expired' => $expired];
    }
}
