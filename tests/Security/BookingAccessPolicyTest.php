<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Tests\Security;

use PHPUnit\Framework\TestCase;
use WEM\PlanningBundle\Security\BookingAccessPolicy;
use WEM\PlanningBundle\Security\UserGrants;

class BookingAccessPolicyTest extends TestCase
{
    private const BOOKING = ['id' => 1, 'pid' => 10, 'resource' => 100];

    private const RESOURCE = ['id' => 100, 'user' => 7];

    public function testAdminCanEverything(): void
    {
        $admin = new UserGrants(true, 1, [], [], false, [], []);
        $policy = new BookingAccessPolicy();

        $this->assertTrue($policy->canBooking($admin, 'delete', self::BOOKING, self::RESOURCE));
        $this->assertTrue($policy->canAccessPlanning($admin, 99));
        $this->assertTrue($policy->canPlanningAction($admin, 'create'));
    }

    public function testPlanningGrantedButResourceNot(): void
    {
        $user = new UserGrants(false, 5, [10], [200], false, ['view', 'confirm'], []);

        $this->assertFalse((new BookingAccessPolicy())->canBooking($user, 'view', self::BOOKING, self::RESOURCE));
    }

    public function testResourceGrantedButPlanningNot(): void
    {
        $user = new UserGrants(false, 5, [11], [100], false, ['view'], []);

        $this->assertFalse((new BookingAccessPolicy())->canBooking($user, 'view', self::BOOKING, self::RESOURCE));
    }

    public function testOwnResourceMatch(): void
    {
        $user = new UserGrants(false, 7, [10], [], true, ['view', 'confirm'], []);
        $policy = new BookingAccessPolicy();

        $this->assertTrue($policy->canBooking($user, 'confirm', self::BOOKING, self::RESOURCE));
        $this->assertTrue($policy->canAccessResource($user, self::RESOURCE));
    }

    public function testOwnResourceNoMatch(): void
    {
        $user = new UserGrants(false, 8, [10], [], true, ['view', 'confirm'], []);

        $this->assertFalse((new BookingAccessPolicy())->canBooking($user, 'confirm', self::BOOKING, self::RESOURCE));
    }

    public function testActionNotGranted(): void
    {
        $user = new UserGrants(false, 5, [10], [100], false, ['view'], []);
        $policy = new BookingAccessPolicy();

        $this->assertTrue($policy->canBooking($user, 'view', self::BOOKING, self::RESOURCE));
        $this->assertFalse($policy->canBooking($user, 'refuse', self::BOOKING, self::RESOURCE));
    }

    public function testUnknownActionDenied(): void
    {
        $user = new UserGrants(false, 5, [10], [100], false, ['view', 'confirm', 'refuse', 'cancel', 'edit', 'delete'], []);

        $this->assertFalse((new BookingAccessPolicy())->canBooking($user, 'hack', self::BOOKING, self::RESOURCE));
    }

    public function testPlanningActions(): void
    {
        $user = new UserGrants(false, 5, [10], [], false, [], ['edit']);
        $policy = new BookingAccessPolicy();

        $this->assertTrue($policy->canPlanningAction($user, 'edit'));
        $this->assertFalse($policy->canPlanningAction($user, 'create'));
        $this->assertTrue($policy->canAccessPlanning($user, 10));
        $this->assertFalse($policy->canAccessPlanning($user, 11));
    }

    public function testVisibleResourceIds(): void
    {
        $user = new UserGrants(false, 7, [10], [101], true, ['view'], []);
        $resources = [['id' => 100, 'user' => 7], ['id' => 101, 'user' => 0], ['id' => 102, 'user' => 3]];

        $this->assertSame([100, 101], (new BookingAccessPolicy())->visibleResourceIds($user, $resources));
    }
}
