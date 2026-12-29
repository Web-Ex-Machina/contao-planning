<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\EventListener\DataContainer;

use Contao\BackendUser;
use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\SecurityBundle\Security;
use WEM\PlanningBundle\Security\BookingAccessPolicy;
use WEM\PlanningBundle\Security\UserGrants;

/**
 * Lists show only the plannings, resources and bookings the user is granted. The
 * voters guard direct URLs; this keeps the lists consistent with them.
 */
class PermissionFilterListener
{
    public function __construct(
        private readonly BookingAccessPolicy $policy,
        private readonly Security $security,
        private readonly Connection $connection,
    ) {
    }

    #[AsCallback(table: 'tl_wem_planning', target: 'config.onload')]
    public function plannings(): void
    {
        if (null !== ($user = $this->grants())) {
            $GLOBALS['TL_DCA']['tl_wem_planning']['list']['sorting']['root'] = $user->plannings ?: [0];
        }
    }

    #[AsCallback(table: 'tl_wem_planning_resource', target: 'config.onload')]
    public function resources(): void
    {
        if (null !== ($user = $this->grants())) {
            $GLOBALS['TL_DCA']['tl_wem_planning_resource']['list']['sorting']['root'] = $this->visibleResources($user) ?: [0];
        }
    }

    #[AsCallback(table: 'tl_wem_planning_booking', target: 'config.onload')]
    public function bookings(): void
    {
        if (null !== ($user = $this->grants())) {
            $GLOBALS['TL_DCA']['tl_wem_planning_booking']['list']['sorting']['filter'][] = ['FIND_IN_SET(resource, ?)', implode(',', $this->visibleResources($user) ?: [0])];
        }
    }

    #[AsCallback(table: 'tl_wem_planning_closure', target: 'config.onload')]
    public function closures(): void
    {
        if (null === ($user = $this->grants())) {
            return;
        }

        $resources = [];

        foreach ($this->connection->fetchAllAssociative('SELECT id, user FROM tl_wem_planning_resource') as $row) {
            $resources[(int) $row['id']] = $row;
        }

        $ids = [];

        foreach ($this->connection->fetchAllAssociative('SELECT id, planning, resource FROM tl_wem_planning_closure') as $closure) {
            if ($this->policy->canAccessClosure($user, $closure, $resources[(int) $closure['resource']] ?? null)) {
                $ids[] = (int) $closure['id'];
            }
        }

        $GLOBALS['TL_DCA']['tl_wem_planning_closure']['list']['sorting']['root'] = $ids ?: [0];
    }

    /**
     * Grants of a non-admin back-office user, null when nothing must be filtered.
     */
    private function grants(): UserGrants|null
    {
        $user = $this->security->getUser();

        if (!$user instanceof BackendUser) {
            return null;
        }

        $grants = UserGrants::fromBackendUser($user);

        return $grants->isAdmin ? null : $grants;
    }

    /**
     * @return list<int>
     */
    private function visibleResources(UserGrants $user): array
    {
        return $this->policy->visibleResourceIds($user, $this->connection->fetchAllAssociative('SELECT id, user FROM tl_wem_planning_resource'));
    }
}
