<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Security\Voter;

use Contao\CoreBundle\Security\DataContainer\CreateAction;
use Contao\CoreBundle\Security\DataContainer\DeleteAction;
use Contao\CoreBundle\Security\DataContainer\ReadAction;
use Contao\CoreBundle\Security\DataContainer\UpdateAction;
use WEM\PlanningBundle\Repository\ResourceRepository;
use WEM\PlanningBundle\Security\BookingAccessPolicy;
use WEM\PlanningBundle\Security\UserGrants;

/**
 * Opening hours follow their resource.
 */
class HoursVoter extends AbstractPlanningVoter
{
    public function __construct(
        BookingAccessPolicy $policy,
        private readonly ResourceRepository $resources,
    ) {
        parent::__construct($policy);
    }

    protected function getTable(): string
    {
        return 'tl_wem_planning_hours';
    }

    protected function decide(UserGrants $user, CreateAction|DeleteAction|ReadAction|UpdateAction $action): bool
    {
        $pids = array_filter([$action instanceof CreateAction ? null : $action->getCurrentPid(), $action instanceof CreateAction || $action instanceof UpdateAction ? $action->getNewPid() : null], static fn ($p): bool => null !== $p);

        foreach ($pids as $pid) {
            $resource = $this->resources->find((int) $pid);

            if (null === $resource || !$this->policy->canAccessResource($user, $resource)) {
                return false;
            }
        }

        return $action instanceof ReadAction || $this->policy->canPlanningAction($user, 'edit');
    }
}
