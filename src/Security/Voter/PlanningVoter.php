<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Security\Voter;

use Contao\CoreBundle\Security\DataContainer\CreateAction;
use Contao\CoreBundle\Security\DataContainer\DeleteAction;
use Contao\CoreBundle\Security\DataContainer\ReadAction;
use Contao\CoreBundle\Security\DataContainer\UpdateAction;
use WEM\PlanningBundle\Security\UserGrants;

class PlanningVoter extends AbstractPlanningVoter
{
    protected function getTable(): string
    {
        return 'tl_wem_planning';
    }

    protected function decide(UserGrants $user, CreateAction|DeleteAction|ReadAction|UpdateAction $action): bool
    {
        if ($action instanceof CreateAction) {
            return $this->policy->canPlanningAction($user, 'create');
        }

        if (!$this->policy->canAccessPlanning($user, (int) $action->getCurrentId())) {
            return false;
        }

        return match (true) {
            $action instanceof ReadAction => true,
            $action instanceof UpdateAction => $this->policy->canPlanningAction($user, 'edit'),
            $action instanceof DeleteAction => $this->policy->canPlanningAction($user, 'delete'),
        };
    }
}
