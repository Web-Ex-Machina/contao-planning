<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Tests\Integration;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Symfony\Component\EventDispatcher\EventDispatcher;
use WEM\PlanningBundle\Availability\AvailabilityCalculator;
use WEM\PlanningBundle\Availability\BookingBusyBlockProvider;
use WEM\PlanningBundle\Availability\ScheduleLoader;
use WEM\PlanningBundle\Booking\Actor;
use WEM\PlanningBundle\Booking\BookingRequest;
use WEM\PlanningBundle\Booking\BookingService;
use WEM\PlanningBundle\Booking\BookingStatus;
use WEM\PlanningBundle\Booking\BookingToken;
use WEM\PlanningBundle\Booking\Event\BookingChangedEvent;
use WEM\PlanningBundle\Booking\Exception\SlotTakenException;
use WEM\PlanningBundle\Booking\Exception\TransitionNotAllowedException;
use WEM\PlanningBundle\Repository\BookingRepository;
use WEM\PlanningBundle\Repository\PlanningRepository;
use WEM\PlanningBundle\Repository\ResourceRepository;
use WEM\PlanningBundle\Util\TimeZoneProvider;

class BookingServiceTest extends DatabaseTestCase
{
    /**
     * @var list<BookingChangedEvent>
     */
    private array $events = [];

    private int $planning;

    private int $resource;

    private int $manualType;

    private int $autoType;

    protected function setUp(): void
    {
        parent::setUp();
        $this->events = [];
        $this->planning = $this->planning(['changeUntil' => 24]);
        $this->resource = $this->resource([$this->planning], ['sorting' => 2]);
        $this->manualType = $this->type($this->planning, [$this->resource]);
        $this->autoType = $this->type($this->planning, [$this->resource], ['autoConfirm' => 1]);
        $this->hours($this->resource, 1, 540, 720);
    }

    public function testBookAutoConfirm(): void
    {
        $result = $this->service()->book($this->request($this->autoType, '2026-03-09 09:00'), $this->now());
        $row = $this->row($result['id']);

        $this->assertSame('confirmed', $row['status']);
        $this->assertSame(self::ts('2026-03-09 09:30'), (int) $row['end']);
        $this->assertSame((new BookingToken('test'))->forBooking($result['id'], $row['tokenNonce']), $result['token']);
        $this->assertSame(hash('sha256', $result['token']), $row['tokenHash']);
        $this->assertSame($this->now()->getTimestamp(), (int) $row['createdAt']);
    }

    public function testBookManualIsPending(): void
    {
        $result = $this->service()->book($this->request($this->manualType, '2026-03-09 09:00'), $this->now());

        $this->assertSame('pending', $this->row($result['id'])['status']);
    }

    public function testRejectsSlotNotOffered(): void
    {
        $this->expectException(SlotTakenException::class);
        $this->service()->book($this->request($this->manualType, '2026-03-09 09:07'), $this->now());
    }

    public function testRejectsResourceOfAnotherPlanning(): void
    {
        $other = $this->planning(['title' => 'Other']);
        $stranger = $this->resource([$other]);
        $this->hours($stranger, 1, 540, 720);

        $this->expectException(SlotTakenException::class);
        $this->service()->book($this->request($this->manualType, '2026-03-09 09:00', $stranger), $this->now());
    }

    public function testRejectsTakenSlot(): void
    {
        $this->booking($this->planning, $this->manualType, $this->resource, '2026-03-09 09:00');

        $this->expectException(SlotTakenException::class);
        $this->service()->book($this->request($this->manualType, '2026-03-09 09:15'), $this->now());
    }

    public function testAnyoneAssignsLowestSorting(): void
    {
        $second = $this->resource([$this->planning], ['name' => 'Paul', 'sorting' => 1]);
        $this->hours($second, 1, 540, 720);
        self::$db->update('tl_wem_planning_type', ['resources' => serialize([(string) $this->resource, (string) $second])], ['id' => $this->manualType]);

        $first = $this->service()->book($this->request($this->manualType, '2026-03-09 09:00', null), $this->now());
        $next = $this->service()->book($this->request($this->manualType, '2026-03-09 09:00', null), $this->now());

        $this->assertSame($second, (int) $this->row($first['id'])['resource']);
        $this->assertSame($this->resource, (int) $this->row($next['id'])['resource']);
    }

    public function testConcurrentBookingOneWins(): void
    {
        $params = (new DsnParser(['mysql' => 'pdo_mysql']))->parse((string) getenv('DATABASE_URL'));
        $other = DriverManager::getConnection($params);
        $other->beginTransaction();
        $other->fetchOne('SELECT id FROM tl_wem_planning_resource WHERE id = ? FOR UPDATE', [$this->resource]);
        $other->insert('tl_wem_planning_booking', ['pid' => $this->planning, 'type' => $this->manualType, 'resource' => $this->resource, 'start' => self::ts('2026-03-09 09:00'), 'end' => self::ts('2026-03-09 09:30'), 'status' => 'pending']);

        self::$db->executeStatement('SET SESSION innodb_lock_wait_timeout = 1');

        try {
            $this->service()->book($this->request($this->manualType, '2026-03-09 09:00'), $this->now());
            $this->fail('Booking must wait for the lock held by the other request.');
        } catch (SlotTakenException) {
        }

        $other->commit();

        $this->expectException(SlotTakenException::class);
        $this->service()->book($this->request($this->manualType, '2026-03-09 09:00'), $this->now());
    }

    public function testMoveManualTypeBackToPending(): void
    {
        $id = $this->service()->book($this->request($this->manualType, '2026-03-09 09:00'), $this->now())['id'];
        $this->service()->confirm($id, $this->now());
        self::$db->update('tl_wem_planning_booking', ['reminderSentAt' => 123], ['id' => $id]);

        $this->service()->move($id, self::dt('2026-03-09 09:15'), Actor::Visitor, $this->now());
        $row = $this->row($id);

        $this->assertSame('pending', $row['status']);
        $this->assertSame(self::ts('2026-03-09 09:15'), (int) $row['start']);
        $this->assertSame(0, (int) $row['reminderSentAt']);
    }

    public function testMoveAutoTypeStaysConfirmed(): void
    {
        $id = $this->service()->book($this->request($this->autoType, '2026-03-09 09:00'), $this->now())['id'];

        $this->service()->move($id, self::dt('2026-03-09 10:00'), Actor::Visitor, $this->now());

        $this->assertSame('confirmed', $this->row($id)['status']);
    }

    public function testMoveToTakenSlotFailsUnlessStaffForces(): void
    {
        $id = $this->service()->book($this->request($this->autoType, '2026-03-09 09:00'), $this->now())['id'];
        $this->booking($this->planning, $this->manualType, $this->resource, '2026-03-09 10:00');

        try {
            $this->service()->move($id, self::dt('2026-03-09 10:00'), Actor::Staff, $this->now());
            $this->fail('Slot is taken.');
        } catch (SlotTakenException) {
        }

        $this->service()->move($id, self::dt('2026-03-09 10:00'), Actor::Staff, $this->now(), force: true);
        $this->assertSame(self::ts('2026-03-09 10:00'), (int) $this->row($id)['start']);
    }

    public function testVisitorCannotCancelInsideChangeUntil(): void
    {
        $id = $this->service()->book($this->request($this->autoType, '2026-03-09 09:00'), $this->now())['id'];

        try {
            $this->service()->cancel($id, Actor::Visitor, self::dt('2026-03-08 10:00'));
            $this->fail('Inside change window.');
        } catch (TransitionNotAllowedException) {
        }

        $this->service()->cancel($id, Actor::Staff, self::dt('2026-03-08 10:00'));
        $row = $this->row($id);

        $this->assertSame('cancelled', $row['status']);
        $this->assertNull($row['tokenHash']);
        $this->assertNull($row['tokenNonce']);
    }

    public function testConfirmAfterStartFails(): void
    {
        $id = $this->service()->book($this->request($this->manualType, '2026-03-09 09:00'), $this->now())['id'];

        $this->expectException(TransitionNotAllowedException::class);
        $this->service()->confirm($id, self::dt('2026-03-09 09:00'));
    }

    public function testRefuseAndExpireCloseTheBooking(): void
    {
        $a = $this->service()->book($this->request($this->manualType, '2026-03-09 09:00'), $this->now())['id'];
        $b = $this->service()->book($this->request($this->manualType, '2026-03-09 10:00'), $this->now())['id'];

        $this->service()->refuse($a, $this->now());
        $this->service()->expire($b);

        $this->assertSame('refused', $this->row($a)['status']);
        $this->assertSame('expired', $this->row($b)['status']);
        $this->assertNull($this->row($b)['tokenHash']);

        $this->expectException(TransitionNotAllowedException::class);
        $this->service()->confirm($a, $this->now());
    }

    public function testStaleStatusIsNotOverwritten(): void
    {
        $id = $this->service()->book($this->request($this->manualType, '2026-03-09 09:00'), $this->now())['id'];
        $stale = $this->row($id);
        $this->service()->cancel($id, Actor::Staff, $this->now());

        $service = $this->service();
        $write = new \ReflectionMethod($service, 'write');

        try {
            $write->invoke($service, $stale, BookingStatus::Confirmed, Actor::Staff, $this->now(), []);
            $this->fail('A change made meanwhile must win.');
        } catch (TransitionNotAllowedException) {
        }

        $this->assertSame('cancelled', $this->row($id)['status']);
    }

    public function testHistoryAndEventDispatched(): void
    {
        $id = $this->service()->book($this->request($this->manualType, '2026-03-09 09:00'), $this->now())['id'];
        $this->service()->confirm($id, $this->now());

        $history = unserialize($this->row($id)['history'], ['allowed_classes' => false]);

        $this->assertSame([null, 'pending'], [$history[0]['from'], $history[0]['to']]);
        $this->assertSame(['pending', 'confirmed', 'staff'], [$history[1]['from'], $history[1]['to'], $history[1]['actor']]);
        $this->assertSame(['booked', 'confirmed'], array_map(static fn (BookingChangedEvent $e): string => $e->event, $this->events));
        $this->assertSame($id, $this->events[1]->bookingId);
    }

    private function service(): BookingService
    {
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(
            BookingChangedEvent::class,
            function (BookingChangedEvent $e): void {
                $this->events[] = $e;
            },
        );
        $bookings = new BookingRepository(self::$db);

        return new BookingService(
            self::$db,
            new PlanningRepository(self::$db),
            new ResourceRepository(self::$db),
            $bookings,
            new ScheduleLoader(self::$db, [new BookingBusyBlockProvider($bookings)]),
            new AvailabilityCalculator(),
            new BookingToken('test'),
            $dispatcher,
            new TimeZoneProvider('Europe/Paris'),
        );
    }

    private function request(int $type, string $start, int|false|null $resource = false): BookingRequest
    {
        return new BookingRequest($this->planning, $type, false === $resource ? $this->resource : $resource, self::dt($start), 'Ada', 'Lovelace', 'ada@example.com', '', '');
    }

    private function now(): \DateTimeImmutable
    {
        return self::dt('2026-03-02 08:00');
    }

    /**
     * @return array<string, mixed>
     */
    private function row(int $id): array
    {
        return self::$db->fetchAssociative('SELECT * FROM tl_wem_planning_booking WHERE id = ?', [$id]);
    }
}
