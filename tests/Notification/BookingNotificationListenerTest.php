<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Tests\Notification;

use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;
use Terminal42\NotificationCenterBundle\NotificationCenter;
use Terminal42\NotificationCenterBundle\Receipt\ReceiptCollection;
use WEM\PlanningBundle\Booking\BookingToken;
use WEM\PlanningBundle\Booking\Event\BookingChangedEvent;
use WEM\PlanningBundle\EventListener\BookingNotificationListener;
use WEM\PlanningBundle\Notification\BookingTokens;
use WEM\PlanningBundle\Notification\ManageUrlGenerator;
use WEM\PlanningBundle\Repository\BookingRepository;
use WEM\PlanningBundle\Repository\PlanningRepository;
use WEM\PlanningBundle\Repository\ResourceRepository;
use WEM\PlanningBundle\Util\TimeZoneProvider;

class BookingNotificationListenerTest extends TestCase
{
    public function testSendsConfiguredNotificationWithTokens(): void
    {
        $sent = [];
        $listener = $this->listener($this->booking(), $sent);

        $listener(new BookingChangedEvent(7, 'confirmed'));

        $this->assertCount(1, $sent);
        [$id, $tokens] = $sent[0];
        $this->assertSame(33, $id);
        $this->assertSame(
            [
                'booking_id' => '7',
                'booking_date' => '09.03.2026',
                'booking_start' => '09:00',
                'booking_end' => '09:30',
                'booking_status' => 'status:confirmed',
                'booking_firstname' => 'Ada',
                'booking_lastname' => 'Lovelace',
                'booking_email' => 'ada@example.com',
                'booking_phone' => '0102',
                'booking_message' => 'Hi',
                'type_title' => 'Haircut',
                'resource_name' => 'Marie',
                'resource_email' => 'marie@example.com',
                'planning_title' => 'Salon',
                'staff_email' => 'staff@example.com',
                'manage_url' => 'https://example.com/manage?booking='.(new BookingToken('s'))->forBooking(7, 'abc'),
            ],
            $tokens,
        );
    }

    public function testSkipsWhenNotConfigured(): void
    {
        $sent = [];
        $this->listener($this->booking(), $sent)(new BookingChangedEvent(7, 'refused'));

        $this->assertSame([], $sent);
    }

    public function testCancelledBookingHasEmptyManageUrl(): void
    {
        $sent = [];
        $this->listener(['status' => 'cancelled', 'tokenNonce' => null] + $this->booking(), $sent)(new BookingChangedEvent(7, 'cancelled'));

        $this->assertSame('', $sent[0][1]['manage_url']);
    }

    /**
     * @return array<string, mixed>
     */
    private function booking(): array
    {
        $tz = new \DateTimeZone('Europe/Paris');

        return [
            'id' => 7, 'pid' => 1, 'type' => 2, 'resource' => 3, 'status' => 'confirmed',
            'start' => (new \DateTimeImmutable('2026-03-09 09:00', $tz))->getTimestamp(),
            'end' => (new \DateTimeImmutable('2026-03-09 09:30', $tz))->getTimestamp(),
            'firstname' => 'Ada', 'lastname' => 'Lovelace', 'email' => 'ada@example.com', 'phone' => '0102', 'message' => 'Hi',
            'tokenNonce' => 'abc',
        ];
    }

    /**
     * @param array<string, mixed>                    $booking
     * @param list<array{int, array<string, string>}> $sent
     */
    private function listener(array $booking, array &$sent): BookingNotificationListener
    {
        $bookings = $this->createStub(BookingRepository::class);
        $bookings
            ->method('find')
            ->willReturn($booking)
        ;

        $plannings = $this->createStub(PlanningRepository::class);
        $plannings
            ->method('find')
            ->willReturn(['id' => 1, 'title' => 'Salon', 'manageJumpTo' => 5, 'staffEmail' => 'staff@example.com', 'nc_confirmed' => 33, 'nc_cancelled' => 34, 'nc_refused' => 0])
        ;

        $plannings
            ->method('findType')
            ->willReturn(['id' => 2, 'title' => 'Haircut'])
        ;

        $resources = $this->createStub(ResourceRepository::class);
        $resources
            ->method('find')
            ->willReturn(['id' => 3, 'name' => 'Marie', 'email' => 'marie@example.com'])
        ;

        $translator = $this->createStub(TranslatorInterface::class);
        $translator
            ->method('trans')
            ->willReturnCallback(static fn (string $id): string => 'status:'.substr($id, strrpos($id, '.') + 1))
        ;

        $urls = $this->createStub(ManageUrlGenerator::class);
        $urls
            ->method('generate')
            ->willReturnCallback(static fn (int $page, string $token): string => 5 === $page ? 'https://example.com/manage?booking='.$token : 'wrong')
        ;

        $nc = $this->createStub(NotificationCenter::class);
        $nc
            ->method('sendNotification')
            ->willReturnCallback(
                static function (int $id, array $tokens) use (&$sent): ReceiptCollection {
                    $sent[] = [$id, $tokens];

                    return new ReceiptCollection();
                },
            )
        ;

        $tokens = new BookingTokens($plannings, $resources, $translator, new TimeZoneProvider('Europe/Paris'), $urls, new BookingToken('s'), 'd.m.Y', 'H:i');

        return new BookingNotificationListener($bookings, $plannings, $tokens, $nc);
    }
}
