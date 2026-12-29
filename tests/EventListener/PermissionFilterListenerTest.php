<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Tests\EventListener;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use WEM\PlanningBundle\EventListener\DataContainer\PermissionFilterListener;
use WEM\PlanningBundle\Security\BookingAccessPolicy;
use WEM\PlanningBundle\Tests\Security\TestUser;

class PermissionFilterListenerTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['TL_DCA'] = ['tl_wem_planning' => ['list' => ['sorting' => []]], 'tl_wem_planning_resource' => ['list' => ['sorting' => []]], 'tl_wem_planning_booking' => ['list' => ['sorting' => []]]];
    }

    public function testNonAdminSeesOnlyGrantedRows(): void
    {
        $listener = $this->listener(['id' => 7, 'wem_planning_plannings' => [10, 12], 'wem_planning_resources' => [101, 'own']]);

        $listener->plannings();
        $listener->resources();
        $listener->bookings();

        $this->assertSame([10, 12], $GLOBALS['TL_DCA']['tl_wem_planning']['list']['sorting']['root']);
        $this->assertSame([100, 101], $GLOBALS['TL_DCA']['tl_wem_planning_resource']['list']['sorting']['root']);
        $this->assertSame([['FIND_IN_SET(resource, ?)', '100,101']], $GLOBALS['TL_DCA']['tl_wem_planning_booking']['list']['sorting']['filter']);
    }

    public function testClosuresFilteredToGrantedScope(): void
    {
        $GLOBALS['TL_DCA']['tl_wem_planning_closure'] = ['list' => ['sorting' => []]];
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn(TestUser::user($this, ['wem_planning_plannings' => [10], 'wem_planning_resources' => [100]]));
        $db = $this->createStub(Connection::class);
        $db
            ->method('fetchAllAssociative')
            ->willReturnCallback(static fn (string $sql): array => str_contains($sql, 'closure')
            ? [['id' => 1, 'planning' => 10, 'resource' => 0], ['id' => 2, 'planning' => 0, 'resource' => 0], ['id' => 3, 'planning' => 11, 'resource' => 0], ['id' => 4, 'planning' => 0, 'resource' => 100]]
            : [['id' => 100, 'user' => 0]])
        ;

        (new PermissionFilterListener(new BookingAccessPolicy(), $security, $db))->closures();

        $this->assertSame([1, 4], $GLOBALS['TL_DCA']['tl_wem_planning_closure']['list']['sorting']['root']);
    }

    public function testNothingGrantedShowsNothing(): void
    {
        $listener = $this->listener([]);

        $listener->plannings();
        $listener->bookings();

        $this->assertSame([0], $GLOBALS['TL_DCA']['tl_wem_planning']['list']['sorting']['root']);
        $this->assertSame([['FIND_IN_SET(resource, ?)', '0']], $GLOBALS['TL_DCA']['tl_wem_planning_booking']['list']['sorting']['filter']);
    }

    public function testAdminUnfiltered(): void
    {
        $listener = $this->listener(['isAdmin' => true]);

        $listener->plannings();
        $listener->bookings();

        $this->assertArrayNotHasKey('root', $GLOBALS['TL_DCA']['tl_wem_planning']['list']['sorting']);
        $this->assertArrayNotHasKey('filter', $GLOBALS['TL_DCA']['tl_wem_planning_booking']['list']['sorting']);
    }

    /**
     * @param array<string, mixed> $grants
     */
    private function listener(array $grants): PermissionFilterListener
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn(TestUser::user($this, $grants));
        $db = $this->createStub(Connection::class);
        $db
            ->method('fetchAllAssociative')
            ->willReturn([['id' => 100, 'user' => 7], ['id' => 101, 'user' => 0], ['id' => 102, 'user' => 3]])
        ;

        return new PermissionFilterListener(new BookingAccessPolicy(), $security, $db);
    }
}
