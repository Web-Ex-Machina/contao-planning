<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Tests\Util;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WEM\PlanningBundle\Util\TimeOfDay;

class TimeOfDayTest extends TestCase
{
    public function testToMinutes(): void
    {
        $this->assertSame(570, TimeOfDay::toMinutes('09:30'));
        $this->assertSame(540, TimeOfDay::toMinutes('9:00'));
        $this->assertSame(1440, TimeOfDay::toMinutes('24:00'));
        $this->assertSame(0, TimeOfDay::toMinutes('00:00'));
    }

    /**
     * @return iterable<array{string}>
     */
    public static function invalid(): iterable
    {
        yield [''];
        yield ['9h30'];
        yield ['25:00'];
        yield ['10:60'];
        yield ['24:01'];
    }

    #[DataProvider('invalid')]
    public function testRejectsInvalid(string $value): void
    {
        $this->expectException(\InvalidArgumentException::class);
        TimeOfDay::toMinutes($value);
    }

    public function testFromMinutes(): void
    {
        $this->assertSame('09:05', TimeOfDay::fromMinutes(545));
        $this->assertSame('24:00', TimeOfDay::fromMinutes(1440));
    }
}
