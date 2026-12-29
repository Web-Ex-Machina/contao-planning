<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Tests\Availability;

use PHPUnit\Framework\TestCase;
use WEM\PlanningBundle\Availability\AvailabilityCalculator;
use WEM\PlanningBundle\Availability\BookingTypeRules;
use WEM\PlanningBundle\Availability\BusyBlock;
use WEM\PlanningBundle\Availability\PlanningRules;
use WEM\PlanningBundle\Availability\ResourceSchedule;
use WEM\PlanningBundle\Availability\Slot;
use WEM\PlanningBundle\Availability\TimeRange;

class AvailabilityCalculatorTest extends TestCase
{
    private const TZ = 'Europe/Paris';

    public function testOpenRangeYieldsSteppedSlots(): void
    {
        $slots = $this->compute([1 => [[540, 600]]]);

        $this->assertSame(['2026-03-02 09:00', '2026-03-02 09:15', '2026-03-02 09:30'], $this->starts($slots));
    }

    public function testTwoRangesLunchBreak(): void
    {
        $starts = $this->starts($this->compute([1 => [[540, 720], [840, 1080]]]));

        $this->assertContains('2026-03-02 11:30', $starts);
        $this->assertNotContains('2026-03-02 11:45', $starts);
        $this->assertNotContains('2026-03-02 13:45', $starts);
        $this->assertContains('2026-03-02 14:00', $starts);
        $this->assertSame('2026-03-02 17:30', end($starts));
    }

    public function testClosureRemovesSlots(): void
    {
        $slots = $this->compute([1 => [[540, 660]]], closures: [$this->range('2026-03-02 09:30', '2026-03-02 10:15')]);

        $this->assertSame(['2026-03-02 09:00', '2026-03-02 10:15', '2026-03-02 10:30'], $this->starts($slots));
    }

    public function testClosureAcrossMidnight(): void
    {
        $slots = $this->compute(
            [7 => [[1320, 1410]], 1 => [[540, 660]]],
            closures: [$this->range('2026-03-08 22:00', '2026-03-09 10:00')],
            from: '2026-03-08 00:00',
            to: '2026-03-10 00:00',
        );

        $this->assertSame(['2026-03-09 10:00', '2026-03-09 10:15', '2026-03-09 10:30'], $this->starts($slots));
    }

    public function testBufferGapIsMaxNotSum(): void
    {
        $busy = [new BusyBlock($this->range('2026-03-02 10:00', '2026-03-02 10:30'), 0, 10)];
        $starts = $this->starts($this->compute([1 => [[600, 720]]], type: new BookingTypeRules(30, 15, 0), busy: $busy));

        $this->assertSame('2026-03-02 10:45', $starts[0]);
    }

    public function testBusyBufferBeforeBlocksEarlierSlot(): void
    {
        $busy = [new BusyBlock($this->range('2026-03-02 10:00', '2026-03-02 10:30'), 20, 0)];
        $starts = $this->starts($this->compute([1 => [[540, 600]]], type: new BookingTypeRules(30, 0, 5), busy: $busy));

        $this->assertSame(['2026-03-02 09:00'], $starts);
    }

    public function testBufferMayFallOutsideHours(): void
    {
        $starts = $this->starts($this->compute([1 => [[540, 600]]], type: new BookingTypeRules(30, 15, 15)));

        $this->assertSame('2026-03-02 09:00', $starts[0]);
        $this->assertSame('2026-03-02 09:30', end($starts));
    }

    public function testPartialTailDropped(): void
    {
        $slots = $this->compute([1 => [[540, 590]]]);

        $this->assertSame(['2026-03-02 09:00', '2026-03-02 09:15'], $this->starts($slots));
    }

    public function testMinNotice(): void
    {
        $slots = $this->compute([1 => [[540, 660]]], rules: $this->rules(minNotice: 2));

        $this->assertSame('2026-03-02 10:00', $this->starts($slots)[0]);
    }

    public function testMaxAhead(): void
    {
        $slots = $this->compute([1 => [[420, 540]]], rules: $this->rules(maxAhead: 7), to: '2026-03-20 00:00');
        $starts = $this->starts($slots);

        $this->assertSame('2026-03-09 08:00', end($starts));
        $this->assertNotContains('2026-03-09 08:15', $starts);
    }

    public function testMultiResourceUnionAndFirstFree(): void
    {
        $hours = [1 => [[540, 570]]];
        $schedules = [new ResourceSchedule(1, 2, $hours, [], []), new ResourceSchedule(2, 1, $hours, [], [])];

        $slots = (new AvailabilityCalculator())->compute($this->rules(), $this->type(), $schedules, $this->dt('2026-03-02 00:00'), $this->dt('2026-03-03 00:00'), $this->dt('2026-03-02 08:00'));

        $this->assertCount(2, $slots);
        $this->assertSame(2, $slots[0]->resourceId);
        $this->assertSame(2, (new AvailabilityCalculator())->firstFreeResource($slots, $this->dt('2026-03-02 09:00')));
        $this->assertNull((new AvailabilityCalculator())->firstFreeResource($slots, $this->dt('2026-03-02 09:15')));
    }

    public function testPlanningScopedHours(): void
    {
        $slots = $this->compute([2 => [[540, 600]]], to: '2026-03-03 00:00');

        $this->assertSame([], $slots);
    }

    public function testDstSpringForward(): void
    {
        $slots = $this->compute([7 => [[60, 240]]], type: new BookingTypeRules(60, 0, 0), rules: $this->rules(step: 60), from: '2026-03-29 00:00', to: '2026-03-30 00:00', now: '2026-03-28 08:00');

        $this->assertSame(['2026-03-29 01:00', '2026-03-29 03:00'], $this->starts($slots));
    }

    public function testDstFallBack(): void
    {
        $slots = $this->compute([7 => [[60, 240]]], type: new BookingTypeRules(60, 0, 0), rules: $this->rules(step: 60), from: '2026-10-25 00:00', to: '2026-10-26 00:00', now: '2026-10-24 08:00');

        $this->assertSame(['2026-10-25 01:00', '2026-10-25 02:00', '2026-10-25 03:00'], $this->starts($slots));
    }

    public function testIsAvailable(): void
    {
        $calc = new AvailabilityCalculator();
        $schedules = [new ResourceSchedule(5, 1, [1 => [[540, 600]]], [], [])];
        $args = [$this->rules(), $this->type(), $schedules, $this->dt('2026-03-02 08:00')];

        $this->assertTrue($calc->isAvailable(...[...$args, 5, $this->dt('2026-03-02 09:15')]));
        $this->assertFalse($calc->isAvailable(...[...$args, 5, $this->dt('2026-03-02 09:07')]));
        $this->assertFalse($calc->isAvailable(...[...$args, 6, $this->dt('2026-03-02 09:15')]));
        $this->assertFalse($calc->isAvailable(...[...$args, 5, $this->dt('2026-03-02 09:45')]));
    }

    /**
     * @param array<int, list<array{0: int, 1: int}>> $hours
     * @param list<TimeRange>                         $closures
     * @param list<BusyBlock>                         $busy
     *
     * @return list<Slot>
     */
    private function compute(array $hours, array $closures = [], array $busy = [], BookingTypeRules|null $type = null, PlanningRules|null $rules = null, string $from = '2026-03-02 00:00', string $to = '2026-03-03 00:00', string $now = '2026-03-02 08:00'): array
    {
        return (new AvailabilityCalculator())->compute(
            $rules ?? $this->rules(),
            $type ?? $this->type(),
            [new ResourceSchedule(1, 1, $hours, $closures, $busy)],
            $this->dt($from),
            $this->dt($to),
            $this->dt($now),
        );
    }

    private function rules(int $step = 15, int $minNotice = 0, int $maxAhead = 60): PlanningRules
    {
        return new PlanningRules(1, $step, $minNotice, $maxAhead, new \DateTimeZone(self::TZ));
    }

    private function type(): BookingTypeRules
    {
        return new BookingTypeRules(30, 0, 0);
    }

    private function dt(string $local): \DateTimeImmutable
    {
        return new \DateTimeImmutable($local, new \DateTimeZone(self::TZ));
    }

    private function range(string $start, string $end): TimeRange
    {
        return new TimeRange($this->dt($start), $this->dt($end));
    }

    /**
     * @param list<Slot> $slots
     *
     * @return list<string>
     */
    private function starts(array $slots): array
    {
        return array_map(static fn (Slot $s): string => $s->start->setTimezone(new \DateTimeZone(self::TZ))->format('Y-m-d H:i'), $slots);
    }
}
