<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Tests\Security;

use Contao\CoreBundle\Security\ContaoCorePermissions;
use Contao\CoreBundle\Security\DataContainer\CreateAction;
use Contao\CoreBundle\Security\DataContainer\DeleteAction;
use Contao\CoreBundle\Security\DataContainer\ReadAction;
use Contao\CoreBundle\Security\DataContainer\UpdateAction;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use WEM\PlanningBundle\Repository\ResourceRepository;
use WEM\PlanningBundle\Security\BookingAccessPolicy;
use WEM\PlanningBundle\Security\Voter\BookingVoter;
use WEM\PlanningBundle\Security\Voter\PlanningVoter;

class BookingVoterTest extends TestCase
{
    private const BOOKING = ['id' => 1, 'pid' => 10, 'resource' => 100];

    public function testReadNeedsViewPlanningAndResource(): void
    {
        $voter = $this->bookingVoter();
        $read = new ReadAction('tl_wem_planning_booking', self::BOOKING);

        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote($voter, ['wem_planning_plannings' => [10], 'wem_planning_resources' => [100], 'wem_planning_bookingp' => ['view']], $read));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote($voter, ['wem_planning_plannings' => [10], 'wem_planning_resources' => [200], 'wem_planning_bookingp' => ['view']], $read));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote($voter, ['wem_planning_plannings' => [10], 'wem_planning_resources' => [100]], $read));
    }

    public function testOwnResource(): void
    {
        $read = new ReadAction('tl_wem_planning_booking', self::BOOKING);

        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote($this->bookingVoter(), ['id' => 7, 'wem_planning_plannings' => [10], 'wem_planning_resources' => ['own'], 'wem_planning_bookingp' => ['view']], $read));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote($this->bookingVoter(), ['id' => 8, 'wem_planning_plannings' => [10], 'wem_planning_resources' => ['own'], 'wem_planning_bookingp' => ['view']], $read));
    }

    public function testUpdateChecksNewResourceToo(): void
    {
        $grants = ['wem_planning_plannings' => [10], 'wem_planning_resources' => [100], 'wem_planning_bookingp' => ['view', 'edit']];

        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote($this->bookingVoter(), $grants, new UpdateAction('tl_wem_planning_booking', self::BOOKING, ['start' => 5])));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote($this->bookingVoter(), $grants, new UpdateAction('tl_wem_planning_booking', self::BOOKING, ['resource' => 200])));
    }

    public function testDeleteNeedsDelete(): void
    {
        $grants = ['wem_planning_plannings' => [10], 'wem_planning_resources' => [100], 'wem_planning_bookingp' => ['view', 'edit']];

        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote($this->bookingVoter(), $grants, new DeleteAction('tl_wem_planning_booking', self::BOOKING)));
    }

    public function testAdmin(): void
    {
        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote($this->bookingVoter(), ['isAdmin' => true], new DeleteAction('tl_wem_planning_booking', self::BOOKING)));
    }

    public function testPlanningVoter(): void
    {
        $voter = new PlanningVoter(new BookingAccessPolicy());
        $grants = ['wem_planning_plannings' => [10], 'wem_planning_planningp' => ['edit']];

        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote($voter, $grants, new ReadAction('tl_wem_planning', ['id' => 10])));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote($voter, $grants, new ReadAction('tl_wem_planning', ['id' => 11])));
        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote($voter, $grants, new UpdateAction('tl_wem_planning', ['id' => 10])));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote($voter, $grants, new CreateAction('tl_wem_planning')));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote($voter, $grants, new DeleteAction('tl_wem_planning', ['id' => 10])));
    }

    private function bookingVoter(): BookingVoter
    {
        $resources = $this->createStub(ResourceRepository::class);
        $resources
            ->method('find')
            ->willReturnCallback(static fn (int $id): array => ['id' => $id, 'user' => 7])
        ;

        return new BookingVoter(new BookingAccessPolicy(), $resources);
    }

    /**
     * @param array<string, mixed> $grants
     */
    private function vote(VoterInterface $voter, array $grants, object $action): int
    {
        $table = $action->getDataSource();

        return $voter->vote(TestUser::token($this, $grants), $action, [ContaoCorePermissions::DC_PREFIX.$table]);
    }
}
