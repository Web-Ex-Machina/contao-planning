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

class BookingVoter extends AbstractPlanningVoter
{
    public function __construct(
        BookingAccessPolicy $policy,
        private readonly ResourceRepository $resources,
    ) {
        parent::__construct($policy);
    }

    protected function getTable(): string
    {
        return 'tl_wem_planning_booking';
    }

    protected function decide(UserGrants $user, CreateAction|DeleteAction|ReadAction|UpdateAction $action): bool
    {
        [$rows, $right] = match (true) {
            $action instanceof ReadAction => [[$action->getCurrent()], 'view'],
            $action instanceof DeleteAction => [[$action->getCurrent()], 'delete'],
            $action instanceof UpdateAction => [[$action->getCurrent(), array_merge($action->getCurrent(), $action->getNew() ?? [])], 'edit'],
            $action instanceof CreateAction => [[$action->getNew() ?? []], 'edit'],
        };

        foreach ($rows as $row) {
            $resourceId = (int) ($row['resource'] ?? 0);

            // A booking being created may not have its resource yet: check the planning only.
            if ($action instanceof CreateAction && 0 === $resourceId) {
                if (!$this->policy->canAccessPlanning($user, (int) ($row['pid'] ?? 0)) || !\in_array('edit', $user->bookingActions, true) && !$user->isAdmin) {
                    return false;
                }

                continue;
            }

            if (!$this->policy->canBooking($user, $right, $row, $this->resources->find($resourceId))) {
                return false;
            }
        }

        return true;
    }
}
