<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Security\Voter;

use Contao\CoreBundle\Security\DataContainer\CreateAction;
use Contao\CoreBundle\Security\DataContainer\DeleteAction;
use Contao\CoreBundle\Security\DataContainer\ReadAction;
use Contao\CoreBundle\Security\DataContainer\UpdateAction;
use WEM\PlanningBundle\Security\UserGrants;

/**
 * Booking types follow their planning; changing them needs the "edit planning" right.
 */
class TypeVoter extends AbstractPlanningVoter
{
    protected function getTable(): string
    {
        return 'tl_wem_planning_type';
    }

    protected function decide(UserGrants $user, CreateAction|DeleteAction|ReadAction|UpdateAction $action): bool
    {
        $pids = array_filter([$action instanceof CreateAction ? null : $action->getCurrentPid(), $action instanceof CreateAction || $action instanceof UpdateAction ? $action->getNewPid() : null], static fn ($p): bool => null !== $p);

        foreach ($pids as $pid) {
            if (!$this->policy->canAccessPlanning($user, (int) $pid)) {
                return false;
            }
        }

        return $action instanceof ReadAction || $this->policy->canPlanningAction($user, 'edit');
    }
}
