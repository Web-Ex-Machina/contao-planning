<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Tests\Integration;

use Symfony\Component\Console\Tester\CommandTester;
use WEM\PlanningBundle\Booking\Event\BookingChangedEvent;
use WEM\PlanningBundle\Command\RunCronCommand;
use WEM\PlanningBundle\Cron\PlanningCron;

class PlanningCronTest extends DatabaseTestCase
{
    /**
     * @var list<string>
     */
    private array $events = [];

    private int $planning;

    private int $type;

    private int $resource;

    protected function setUp(): void
    {
        parent::setUp();
        $this->events = [];
        $this->planning = $this->planning(['reminderBefore' => 24, 'expireAfter' => 48]);
        $this->resource = $this->resource([$this->planning]);
        $this->type = $this->type($this->planning, [$this->resource]);
    }

    public function testSendsReminderOnce(): void
    {
        $id = $this->booking($this->planning, $this->type, $this->resource, '2026-03-10 09:00');
        $this->booking($this->planning, $this->type, $this->resource, '2026-03-12 09:00');

        $this->assertSame(['reminders' => 0, 'expired' => 0], $this->cron()->run(self::dt('2026-03-09 08:59')));
        $this->assertSame(['reminders' => 1, 'expired' => 0], $this->cron()->run(self::dt('2026-03-09 09:00')));
        $this->assertSame(['reminders' => 0, 'expired' => 0], $this->cron()->run(self::dt('2026-03-09 10:00')));
        $this->assertSame(["reminder:$id"], $this->events);
        $this->assertSame(self::ts('2026-03-09 09:00'), (int) self::$db->fetchOne('SELECT reminderSentAt FROM tl_wem_planning_booking WHERE id = ?', [$id]));
    }

    public function testBookingMadeInsideWindowGetsReminder(): void
    {
        $this->booking($this->planning, $this->type, $this->resource, '2026-03-10 09:00', row: ['createdAt' => self::ts('2026-03-10 07:00')]);

        $this->assertSame(1, $this->cron()->run(self::dt('2026-03-10 08:00'))['reminders']);
    }

    public function testNoReminderForPendingOrPastOrDisabled(): void
    {
        $this->booking($this->planning, $this->type, $this->resource, '2026-03-10 09:00', status: 'pending', row: ['createdAt' => self::ts('2026-03-10 07:00')]);
        $this->booking($this->planning, $this->type, $this->resource, '2026-03-09 09:00');
        $off = $this->planning(['title' => 'Off', 'reminderBefore' => 0]);
        $this->booking($off, $this->type, $this->resource, '2026-03-10 09:00');

        $this->assertSame(0, $this->cron()->run(self::dt('2026-03-10 08:00'))['reminders']);
    }

    public function testExpiresAfterDelay(): void
    {
        $id = $this->booking($this->planning, $this->type, $this->resource, '2026-03-20 09:00', status: 'pending', row: ['createdAt' => self::ts('2026-03-01 09:00')]);

        $this->assertSame(0, $this->cron()->run(self::dt('2026-03-03 08:59'))['expired']);
        $this->assertSame(1, $this->cron()->run(self::dt('2026-03-03 09:00'))['expired']);
        $this->assertSame('expired', self::$db->fetchOne('SELECT status FROM tl_wem_planning_booking WHERE id = ?', [$id]));
        $this->assertSame(["expired:$id"], $this->events);
    }

    public function testExpiresWhenStartPassed(): void
    {
        self::$db->update('tl_wem_planning', ['expireAfter' => 0], ['id' => $this->planning]);
        $this->booking($this->planning, $this->type, $this->resource, '2026-03-02 09:00', status: 'pending', row: ['createdAt' => self::ts('2026-03-01 09:00')]);

        $this->assertSame(1, $this->cron()->run(self::dt('2026-03-02 09:00'))['expired']);
    }

    public function testExpireAfterZeroNeverExpiresBeforeStart(): void
    {
        self::$db->update('tl_wem_planning', ['expireAfter' => 0], ['id' => $this->planning]);
        $this->booking($this->planning, $this->type, $this->resource, '2026-06-01 09:00', status: 'pending', row: ['createdAt' => self::ts('2026-01-01 09:00')]);
        $this->booking($this->planning, $this->type, $this->resource, '2026-03-02 09:00', status: 'confirmed', row: ['createdAt' => self::ts('2026-01-01 09:00')]);

        $this->assertSame(0, $this->cron()->run(self::dt('2026-03-05 09:00'))['expired']);
    }

    public function testCommandOutput(): void
    {
        $tester = new CommandTester(new RunCronCommand($this->cron()));

        $this->assertSame(0, $tester->execute([]));
        $this->assertStringContainsString('Reminders: 0, expired: 0', $tester->getDisplay());
    }

    private function cron(): PlanningCron
    {
        $s = new IntegrationServices(self::$db);
        $s->dispatcher->addListener(
            BookingChangedEvent::class,
            function (BookingChangedEvent $e): void {
                $this->events[] = $e->event.':'.$e->bookingId;
            },
        );

        return new PlanningCron($s->bookings, $s->bookingService, $s->dispatcher);
    }
}
