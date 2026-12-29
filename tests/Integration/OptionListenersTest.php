<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Tests\Integration;

use Contao\DataContainer;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Translation\TranslatorInterface;
use WEM\PlanningBundle\EventListener\DataContainer\HoursListener;
use WEM\PlanningBundle\EventListener\DataContainer\ResourceOptionsListener;

class OptionListenersTest extends DatabaseTestCase
{
    public function testResourceOptionsOnlyFromParentPlanning(): void
    {
        $a = $this->planning();
        $b = $this->planning(['title' => 'Other']);
        $r1 = $this->resource([$a, $b], ['name' => 'Marie', 'sorting' => 2]);
        $r2 = $this->resource([$b], ['name' => 'Paul']);
        $r3 = $this->resource([$a], ['name' => 'Zoe', 'sorting' => 1]);

        $options = (new ResourceOptionsListener(self::$db, $this->createStub(TranslatorInterface::class)))->forParentPlanning($this->dc(['pid' => $a]));

        $this->assertSame([$r3 => 'Zoe', $r1 => 'Marie'], $options);
        $this->assertArrayNotHasKey($r2, $options);
    }

    public function testClosureResourceOptionsAllWhenNoPlanning(): void
    {
        $a = $this->planning();
        $this->resource([$a]);
        $this->resource([], ['name' => 'Paul']);

        $this->assertCount(2, (new ResourceOptionsListener(self::$db, $this->createStub(TranslatorInterface::class)))->forClosure($this->dc(['planning' => 0])));
        $this->assertCount(1, (new ResourceOptionsListener(self::$db, $this->createStub(TranslatorInterface::class)))->forClosure($this->dc(['planning' => $a])));
    }

    public function testHoursPlanningOptionsAreResourcePlanningsPlusAll(): void
    {
        $a = $this->planning(['title' => 'A']);
        $b = $this->planning(['title' => 'B']);
        $this->planning(['title' => 'C']);
        $r = $this->resource([$a, $b]);

        $translator = $this->createStub(TranslatorInterface::class);
        $translator
            ->method('trans')
            ->willReturn('All')
        ;

        $options = $this->hoursListener($translator, [])->planningOptions($this->dc(['pid' => $r]));

        $this->assertSame([0 => 'All', $a => 'A', $b => 'B'], $options);
    }

    public function testEndComparedWithSubmittedStart(): void
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator
            ->method('trans')
            ->willReturnArgument(0)
        ;

        $this->assertSame(600, $this->hoursListener($translator, ['startTime' => '08:00'])->saveEnd('10:00', $this->dc(['startTime' => 840])));

        $this->expectExceptionMessage('tl_wem_planning_hours.endBeforeStart');
        $this->hoursListener($translator, ['startTime' => '13:00'])->saveEnd('12:30', $this->dc(['startTime' => 540]));
    }

    public function testEndBeforeStartRejected(): void
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator
            ->method('trans')
            ->willReturnArgument(0)
        ;
        $listener = $this->hoursListener($translator, []);

        $this->assertSame(600, $listener->saveEnd('10:00', $this->dc(['startTime' => 540])));

        $this->expectExceptionMessage('tl_wem_planning_hours.endBeforeStart');
        $listener->saveEnd('09:00', $this->dc(['startTime' => 540]));
    }

    /**
     * @param array<string, string> $post
     */
    private function hoursListener(TranslatorInterface $translator, array $post): HoursListener
    {
        $stack = new RequestStack();
        $stack->push(Request::create('/contao', 'POST', $post));

        return new HoursListener(self::$db, $translator, $stack);
    }

    /**
     * @param array<string, mixed> $record
     */
    private function dc(array $record): DataContainer
    {
        $dc = $this->createStub(DataContainer::class);
        $dc
            ->method('getCurrentRecord')
            ->willReturn($record)
        ;

        return $dc;
    }
}
