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

class ClosureVoter extends AbstractPlanningVoter
{
    public function __construct(
        BookingAccessPolicy $policy,
        private readonly ResourceRepository $resources,
    ) {
        parent::__construct($policy);
    }

    protected function getTable(): string
    {
        return 'tl_wem_planning_closure';
    }

    protected function decide(UserGrants $user, CreateAction|DeleteAction|ReadAction|UpdateAction $action): bool
    {
        $rows = match (true) {
            $action instanceof CreateAction => [$action->getNew() ?? []],
            $action instanceof UpdateAction => [$action->getCurrent(), array_merge($action->getCurrent(), $action->getNew() ?? [])],
            default => [$action->getCurrent() ?? []],
        };

        foreach ($rows as $row) {
            $resourceId = (int) ($row['resource'] ?? 0);

            if (!$this->policy->canAccessClosure($user, $row, $resourceId > 0 ? $this->resources->find($resourceId) : null)) {
                return false;
            }
        }

        return $action instanceof ReadAction || $this->policy->canPlanningAction($user, 'edit');
    }
}
