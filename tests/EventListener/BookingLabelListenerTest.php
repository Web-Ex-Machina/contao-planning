<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Tests\EventListener;

use Contao\DataContainer;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;
use WEM\PlanningBundle\EventListener\DataContainer\BookingLabelListener;
use WEM\PlanningBundle\Util\TimeZoneProvider;

class BookingLabelListenerTest extends TestCase
{
    public function testVisitorInputIsEscaped(): void
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator
            ->method('trans')
            ->willReturn('Pending')
        ;

        $label = (new BookingLabelListener($translator, new TimeZoneProvider('Europe/Paris'), 'd.m.Y H:i'))(
            ['start' => (new \DateTimeImmutable('2026-03-09 09:00', new \DateTimeZone('Europe/Paris')))->getTimestamp(), 'lastname' => '<img src=x onerror=alert(1)>', 'firstname' => 'A"b', 'status' => 'pending'],
            '',
            $this->createStub(DataContainer::class),
        );

        $this->assertStringNotContainsString('<img', $label);
        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $label);
        $this->assertStringContainsString('A&quot;b', $label);
        $this->assertStringContainsString('09.03.2026 09:00', $label);
        $this->assertStringContainsString('Pending', $label);
    }
}
