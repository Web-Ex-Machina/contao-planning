<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Tests\Integration;

use Doctrine\DBAL\Connection;
use Symfony\Component\EventDispatcher\EventDispatcher;
use WEM\PlanningBundle\Availability\AvailabilityCalculator;
use WEM\PlanningBundle\Availability\BookingBusyBlockProvider;
use WEM\PlanningBundle\Availability\ScheduleLoader;
use WEM\PlanningBundle\Booking\BookingService;
use WEM\PlanningBundle\Booking\BookingToken;
use WEM\PlanningBundle\Front\SlotBrowser;
use WEM\PlanningBundle\Repository\BookingRepository;
use WEM\PlanningBundle\Repository\PlanningRepository;
use WEM\PlanningBundle\Repository\ResourceRepository;
use WEM\PlanningBundle\Util\TimeZoneProvider;

/**
 * Real services wired by hand on the test connection.
 */
final class IntegrationServices
{
    public readonly PlanningRepository $plannings;

    public readonly ResourceRepository $resources;

    public readonly BookingRepository $bookings;

    public readonly ScheduleLoader $loader;

    public readonly AvailabilityCalculator $calculator;

    public readonly BookingToken $tokens;

    public readonly TimeZoneProvider $timeZone;

    public readonly BookingService $bookingService;

    public readonly SlotBrowser $slotBrowser;

    public function __construct(
        Connection $db,
        public readonly EventDispatcher $dispatcher = new EventDispatcher(),
    ) {
        $this->plannings = new PlanningRepository($db);
        $this->resources = new ResourceRepository($db);
        $this->bookings = new BookingRepository($db);
        $this->loader = new ScheduleLoader($db, [new BookingBusyBlockProvider($this->bookings)]);
        $this->calculator = new AvailabilityCalculator();
        $this->tokens = new BookingToken('test');
        $this->timeZone = new TimeZoneProvider('Europe/Paris');
        $this->slotBrowser = new SlotBrowser($this->plannings, $this->loader, $this->calculator, $this->timeZone);
        $this->bookingService = new BookingService($db, $this->plannings, $this->resources, $this->bookings, $this->loader, $this->calculator, $this->tokens, $dispatcher, $this->timeZone);
    }
}
