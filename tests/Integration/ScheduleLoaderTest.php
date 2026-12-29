<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Tests\Integration;

use WEM\PlanningBundle\Availability\BookingBusyBlockProvider;
use WEM\PlanningBundle\Availability\ScheduleLoader;
use WEM\PlanningBundle\Availability\TimeRange;
use WEM\PlanningBundle\Repository\BookingRepository;

class ScheduleLoaderTest extends DatabaseTestCase
{
    public function testHoursFilteredByPlanning(): void
    {
        $a = $this->planning();
        $b = $this->planning(['title' => 'Other']);
        $r = $this->resource([$a, $b]);
        $t = $this->type($a, [$r]);
        $this->hours($r, 1, 540, 600, 0);
        $this->hours($r, 2, 540, 600, $a);
        $this->hours($r, 3, 540, 600, $b);

        [$schedule] = $this->loader()->load($a, $t, [$r], $this->week());

        $this->assertSame([1 => [[540, 600]], 2 => [[540, 600]]], $schedule->weeklyHours);
        $this->assertSame(128, $schedule->sorting);
    }

    public function testClosuresPlanningAndResourceScopes(): void
    {
        $a = $this->planning();
        $b = $this->planning(['title' => 'Other']);
        $r1 = $this->resource([$a, $b]);
        $r2 = $this->resource([$a], ['name' => 'Paul']);
        $t = $this->type($a, [$r1, $r2]);
        $closure = fn (int $p, int $r, string $label) => $this->insert('tl_wem_planning_closure', ['planning' => $p, 'resource' => $r, 'start' => self::ts('2026-03-03 00:00'), 'end' => self::ts('2026-03-04 00:00'), 'label' => $label]);
        $closure(0, $r1, 'holiday r1');
        $closure($a, 0, 'all of A');
        $closure($b, 0, 'all of B');
        $closure($a, $r2, 'r2 in A');
        $this->insert('tl_wem_planning_closure', ['planning' => 0, 'resource' => $r1, 'start' => self::ts('2026-04-01 00:00'), 'end' => self::ts('2026-04-02 00:00'), 'label' => 'outside window']);

        [$s1, $s2] = $this->loader()->load($a, $t, [$r1, $r2], $this->week());

        $this->assertCount(2, $s1->closures);
        $this->assertCount(2, $s2->closures);

        [$s1InB] = $this->loader()->load($b, $t, [$r1], $this->week());
        $this->assertCount(2, $s1InB->closures);
    }

    public function testBusyAcrossPlannings(): void
    {
        $a = $this->planning();
        $b = $this->planning(['title' => 'Other']);
        $r = $this->resource([$a, $b]);
        $ta = $this->type($a, [$r]);
        $tb = $this->type($b, [$r], ['bufferBefore' => 5, 'bufferAfter' => 10]);
        $this->booking($b, $tb, $r, '2026-03-02 10:00');

        [$schedule] = $this->loader()->load($a, $ta, [$r], $this->week());

        $this->assertCount(1, $schedule->busy);
        $this->assertSame(self::ts('2026-03-02 10:00'), $schedule->busy[0]->range->start->getTimestamp());
        $this->assertSame(self::ts('2026-03-02 10:30'), $schedule->busy[0]->range->end->getTimestamp());
        $this->assertSame(5, $schedule->busy[0]->bufferBefore);
        $this->assertSame(10, $schedule->busy[0]->bufferAfter);
    }

    public function testCancelledBookingNotBusy(): void
    {
        $a = $this->planning();
        $r = $this->resource([$a]);
        $t = $this->type($a, [$r]);

        foreach (['cancelled', 'refused', 'expired'] as $status) {
            $this->booking($a, $t, $r, '2026-03-02 10:00', status: $status);
        }

        $this->booking($a, $t, $r, '2026-03-02 11:00', status: 'pending');
        $this->booking($a, $t, $r, '2026-03-02 12:00', status: 'awaiting_payment');

        [$schedule] = $this->loader()->load($a, $t, [$r], $this->week());

        $this->assertCount(2, $schedule->busy);
    }

    public function testIgnoreBookingId(): void
    {
        $a = $this->planning();
        $r = $this->resource([$a]);
        $t = $this->type($a, [$r]);
        $id = $this->booking($a, $t, $r, '2026-03-02 10:00');

        [$schedule] = $this->loader()->load($a, $t, [$r], $this->week(), $id);

        $this->assertSame([], $schedule->busy);
    }

    public function testBusyOutsideWindowIgnored(): void
    {
        $a = $this->planning();
        $r = $this->resource([$a]);
        $t = $this->type($a, [$r]);
        $this->booking($a, $t, $r, '2026-04-02 10:00');

        [$schedule] = $this->loader()->load($a, $t, [$r], $this->week());

        $this->assertSame([], $schedule->busy);
    }

    private function loader(): ScheduleLoader
    {
        return new ScheduleLoader(self::$db, [new BookingBusyBlockProvider(new BookingRepository(self::$db))]);
    }

    private function week(): TimeRange
    {
        return new TimeRange(self::dt('2026-03-02 00:00'), self::dt('2026-03-09 00:00'));
    }
}
