<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Tests\Front;

use PHPUnit\Framework\TestCase;
use WEM\PlanningBundle\Front\BookingFlow;

class BookingFlowTest extends TestCase
{
    private const TYPES = [['id' => 1], ['id' => 2]];

    private const RESOURCES = [['id' => 10], ['id' => 11]];

    public function testStartsAtType(): void
    {
        $this->assertSame('type', (new BookingFlow())->resolve([], self::TYPES, self::RESOURCES, null)->step);
    }

    public function testSkipsSingleTypeAndResource(): void
    {
        $state = (new BookingFlow())->resolve([], [['id' => 1]], [['id' => 10]], null);

        $this->assertSame('day', $state->step);
        $this->assertSame(1, $state->typeId);
        $this->assertSame(10, $state->resourceId);
        $this->assertFalse($state->anyResource);
    }

    public function testUnknownResourceFallsBack(): void
    {
        $state = (new BookingFlow())->resolve(['type' => '2', 'resource' => '99'], self::TYPES, self::RESOURCES, null);

        $this->assertSame('resource', $state->step);
        $this->assertSame(2, $state->typeId);
    }

    public function testUnknownTypeFallsBack(): void
    {
        $this->assertSame('type', (new BookingFlow())->resolve(['type' => '7'], self::TYPES, self::RESOURCES, null)->step);
    }

    public function testFixedType(): void
    {
        $state = (new BookingFlow())->resolve(['type' => '1'], self::TYPES, self::RESOURCES, 2);

        $this->assertSame('resource', $state->step);
        $this->assertSame(2, $state->typeId);
        $this->assertTrue($state->typeFixed);
    }

    public function testAnyResource(): void
    {
        $state = (new BookingFlow())->resolve(['type' => '1', 'resource' => 'any'], self::TYPES, self::RESOURCES, null);

        $this->assertSame('day', $state->step);
        $this->assertNull($state->resourceId);
        $this->assertTrue($state->anyResource);
    }

    public function testDaySlotAndForm(): void
    {
        $flow = new BookingFlow();
        $base = ['type' => '1', 'resource' => '10', 'week' => '2026-W11'];

        $this->assertSame('2026-W11', $flow->resolve($base, self::TYPES, self::RESOURCES, null)->week);
        $this->assertSame('slot', $flow->resolve($base + ['day' => '2026-03-09'], self::TYPES, self::RESOURCES, null)->step);

        $state = $flow->resolve($base + ['day' => '2026-03-09', 'slot' => '2026-03-09T09:15'], self::TYPES, self::RESOURCES, null);
        $this->assertSame('form', $state->step);
        $this->assertSame('2026-03-09T09:15', $state->slot);
    }

    public function testInvalidValuesAreDropped(): void
    {
        $flow = new BookingFlow();
        $base = ['type' => '1', 'resource' => '10'];

        $this->assertNull($flow->resolve($base + ['week' => '2026-W99'], self::TYPES, self::RESOURCES, null)->week);
        $this->assertSame('day', $flow->resolve($base + ['day' => '2026-02-30'], self::TYPES, self::RESOURCES, null)->step);
        $this->assertSame('slot', $flow->resolve($base + ['day' => '2026-03-09', 'slot' => '2026-03-10T09:15'], self::TYPES, self::RESOURCES, null)->step);
        $this->assertSame('slot', $flow->resolve($base + ['day' => '2026-03-09', 'slot' => '<script>'], self::TYPES, self::RESOURCES, null)->step);
    }

    public function testNoResourceForTypeStaysOnResourceStep(): void
    {
        $this->assertSame('resource', (new BookingFlow())->resolve(['type' => '1'], self::TYPES, [], null)->step);
    }
}
