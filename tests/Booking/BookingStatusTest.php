<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Tests\Booking;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WEM\PlanningBundle\Booking\BookingStatus;

class BookingStatusTest extends TestCase
{
    private const ALLOWED = [
        'awaiting_payment' => ['pending', 'confirmed', 'expired'],
        'pending' => ['pending', 'confirmed', 'refused', 'cancelled', 'expired'],
        'confirmed' => ['pending', 'confirmed', 'cancelled'],
        'refused' => [],
        'cancelled' => [],
        'expired' => [],
    ];

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function pairs(): iterable
    {
        foreach (self::ALLOWED as $from => $targets) {
            foreach (array_keys(self::ALLOWED) as $to) {
                yield "$from → $to" => [$from, $to, \in_array($to, $targets, true)];
            }
        }
    }

    #[DataProvider('pairs')]
    public function testTransitionMatrix(string $from, string $to, bool $allowed): void
    {
        $this->assertSame($allowed, BookingStatus::from($from)->canTransitionTo(BookingStatus::from($to)));
    }

    public function testValues(): void
    {
        $this->assertSame(['awaiting_payment', 'pending', 'confirmed', 'refused', 'cancelled', 'expired'], BookingStatus::values());
    }
}
