<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Tests\Integration;

use Contao\DataContainer;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Translation\TranslatorInterface;
use WEM\PlanningBundle\EventListener\DataContainer\BookingAvailabilityListener;

class BookingAvailabilityListenerTest extends DatabaseTestCase
{
    private int $planning;

    private int $resource;

    private int $type;

    private int $id;

    protected function setUp(): void
    {
        parent::setUp();
        $this->planning = $this->planning();
        $this->resource = $this->resource([$this->planning]);
        $this->type = $this->type($this->planning, [$this->resource]);
        $this->hours($this->resource, 1, 540, 720);
        $this->id = $this->booking($this->planning, $this->type, $this->resource, '2026-03-09 09:00');
        $this->booking($this->planning, $this->type, $this->resource, '2026-03-09 10:00');
    }

    public function testEditOverlapWarnsUnlessForced(): void
    {
        try {
            $this->listener([])->checkStart(self::ts('2026-03-09 10:15'), $this->dc());
            $this->fail('Overlap must be refused.');
        } catch (\RuntimeException $e) {
            $this->assertSame('MSC.wem_planning.be.slotTaken', $e->getMessage());
        }

        $this->assertSame(self::ts('2026-03-09 10:15'), $this->listener(['forceSlot' => '1'])->checkStart(self::ts('2026-03-09 10:15'), $this->dc()));
    }

    public function testFreeTimeOffGridAccepted(): void
    {
        $this->assertSame(self::ts('2026-03-09 09:07'), $this->listener([])->checkStart(self::ts('2026-03-09 09:07'), $this->dc()));
    }

    public function testOutsideHoursRefused(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->listener([])->checkStart(self::ts('2026-03-09 07:00'), $this->dc());
    }

    public function testChangedResourceIsChecked(): void
    {
        $other = $this->resource([$this->planning], ['name' => 'Paul']);

        $this->expectException(\RuntimeException::class);
        $this->listener(['resource' => (string) $other])->checkStart(self::ts('2026-03-09 09:00'), $this->dc());
    }

    public function testEndFollowsStartAndDuration(): void
    {
        self::$db->update('tl_wem_planning_booking', ['start' => self::ts('2026-03-09 11:00')], ['id' => $this->id]);
        $this->listener([])->updateEnd($this->dc());

        $this->assertSame(self::ts('2026-03-09 11:30'), (int) self::$db->fetchOne('SELECT end FROM tl_wem_planning_booking WHERE id = ?', [$this->id]));
    }

    private function dc(): DataContainer
    {
        $dc = $this->createStub(DataContainer::class);
        $dc
            ->method('getCurrentRecord')
            ->willReturnCallback(fn (): array => self::$db->fetchAssociative('SELECT * FROM tl_wem_planning_booking WHERE id = ?', [$this->id]))
        ;

        $dc
            ->method('__get')
            ->willReturnCallback(fn (string $k): mixed => 'id' === $k ? $this->id : null)
        ;

        return $dc;
    }

    /**
     * @param array<string, string> $post
     */
    private function listener(array $post): BookingAvailabilityListener
    {
        $s = new IntegrationServices(self::$db);
        $stack = new RequestStack();
        $stack->push(Request::create('/contao', 'POST', $post));
        $translator = $this->createStub(TranslatorInterface::class);
        $translator
            ->method('trans')
            ->willReturnArgument(0)
        ;

        return new BookingAvailabilityListener($s->plannings, $s->bookings, $s->loader, $s->calculator, $s->timeZone, $stack, $translator, self::$db);
    }
}
