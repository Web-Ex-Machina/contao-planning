<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Security\Voter;

use Contao\BackendUser;
use Contao\CoreBundle\Security\DataContainer\CreateAction;
use Contao\CoreBundle\Security\DataContainer\DeleteAction;
use Contao\CoreBundle\Security\DataContainer\ReadAction;
use Contao\CoreBundle\Security\DataContainer\UpdateAction;
use Contao\CoreBundle\Security\Voter\DataContainer\AbstractDataContainerVoter;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use WEM\PlanningBundle\Security\BookingAccessPolicy;
use WEM\PlanningBundle\Security\UserGrants;

abstract class AbstractPlanningVoter extends AbstractDataContainerVoter
{
    public function __construct(protected readonly BookingAccessPolicy $policy)
    {
    }

    protected function hasAccess(TokenInterface $token, CreateAction|DeleteAction|ReadAction|UpdateAction $action): bool
    {
        $user = $token->getUser();

        if (!$user instanceof BackendUser) {
            return false;
        }

        return $this->decide(UserGrants::fromBackendUser($user), $action);
    }

    abstract protected function decide(UserGrants $user, CreateAction|DeleteAction|ReadAction|UpdateAction $action): bool;
}
