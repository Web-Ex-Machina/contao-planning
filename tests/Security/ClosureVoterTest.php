<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Tests\Security;

use Contao\CoreBundle\Security\ContaoCorePermissions;
use Contao\CoreBundle\Security\DataContainer\CreateAction;
use Contao\CoreBundle\Security\DataContainer\ReadAction;
use Contao\CoreBundle\Security\DataContainer\UpdateAction;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use WEM\PlanningBundle\Repository\ResourceRepository;
use WEM\PlanningBundle\Security\BookingAccessPolicy;
use WEM\PlanningBundle\Security\Voter\ClosureVoter;

class ClosureVoterTest extends TestCase
{
    private const GRANTS = ['wem_planning_plannings' => [10], 'wem_planning_resources' => [100], 'wem_planning_planningp' => ['edit']];

    public function testGrantedPlanningAndResource(): void
    {
        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote(self::GRANTS, new ReadAction('tl_wem_planning_closure', ['planning' => 10, 'resource' => 0])));
        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote(self::GRANTS, new ReadAction('tl_wem_planning_closure', ['planning' => 0, 'resource' => 100])));
        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote(self::GRANTS, new UpdateAction('tl_wem_planning_closure', ['planning' => 10, 'resource' => 100])));
    }

    public function testOtherPlanningOrResourceDenied(): void
    {
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote(self::GRANTS, new ReadAction('tl_wem_planning_closure', ['planning' => 11, 'resource' => 0])));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote(self::GRANTS, new ReadAction('tl_wem_planning_closure', ['planning' => 10, 'resource' => 200])));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote(self::GRANTS, new UpdateAction('tl_wem_planning_closure', ['planning' => 10, 'resource' => 0], ['planning' => 11])));
    }

    public function testSiteWideClosureAdminOnly(): void
    {
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote(self::GRANTS, new ReadAction('tl_wem_planning_closure', ['planning' => 0, 'resource' => 0])));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote(self::GRANTS, new CreateAction('tl_wem_planning_closure', ['planning' => 0, 'resource' => 0])));
        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote(['isAdmin' => true], new CreateAction('tl_wem_planning_closure', ['planning' => 0, 'resource' => 0])));
    }

    public function testWriteNeedsEditRight(): void
    {
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['wem_planning_planningp' => []] + self::GRANTS, new UpdateAction('tl_wem_planning_closure', ['planning' => 10, 'resource' => 0])));
    }

    /**
     * @param array<string, mixed> $grants
     */
    private function vote(array $grants, object $action): int
    {
        $resources = $this->createStub(ResourceRepository::class);
        $resources
            ->method('find')
            ->willReturnCallback(static fn (int $id): array => ['id' => $id, 'user' => 0])
        ;

        return (new ClosureVoter(new BookingAccessPolicy(), $resources))->vote(TestUser::token($this, $grants), $action, [ContaoCorePermissions::DC_PREFIX.'tl_wem_planning_closure']);
    }
}
