<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Security;

/**
 * Who may see and act on plannings, resources and bookings. No framework code.
 */
class BookingAccessPolicy
{
    public const BOOKING_ACTIONS = ['view', 'confirm', 'refuse', 'cancel', 'edit', 'delete'];

    public const PLANNING_ACTIONS = ['create', 'edit', 'delete'];

    public function canAccessPlanning(UserGrants $user, int $planningId): bool
    {
        return $user->isAdmin || \in_array($planningId, $user->plannings, true);
    }

    public function canPlanningAction(UserGrants $user, string $action): bool
    {
        return $user->isAdmin || (\in_array($action, self::PLANNING_ACTIONS, true) && \in_array($action, $user->planningActions, true));
    }

    /**
     * @param array<string, mixed> $resource
     */
    public function canAccessResource(UserGrants $user, array $resource): bool
    {
        return $user->isAdmin
            || \in_array((int) $resource['id'], $user->resources, true)
            || ($user->ownResources && (int) ($resource['user'] ?? 0) === $user->userId && $user->userId > 0);
    }

    /**
     * @param array<string, mixed>      $booking
     * @param array<string, mixed>|null $resource the booking's resource row
     */
    public function canBooking(UserGrants $user, string $action, array $booking, array|null $resource): bool
    {
        if ($user->isAdmin) {
            return true;
        }

        return \in_array($action, self::BOOKING_ACTIONS, true)
            && \in_array($action, $user->bookingActions, true)
            && $this->canAccessPlanning($user, (int) $booking['pid'])
            && null !== $resource
            && $this->canAccessResource($user, $resource);
    }

    /**
     * Closure scope: planning 0 = every planning, resource 0 = every resource of the
     * planning. A site-wide closure (both 0) is admin-only.
     *
     * @param array<string, mixed>      $closure
     * @param array<string, mixed>|null $resource the closure's resource row (when resource > 0)
     */
    public function canAccessClosure(UserGrants $user, array $closure, array|null $resource): bool
    {
        if ($user->isAdmin) {
            return true;
        }

        $planningId = (int) ($closure['planning'] ?? 0);
        $resourceId = (int) ($closure['resource'] ?? 0);

        if (0 === $planningId && 0 === $resourceId) {
            return false;
        }

        if ($planningId > 0 && !$this->canAccessPlanning($user, $planningId)) {
            return false;
        }

        return 0 === $resourceId || (null !== $resource && $this->canAccessResource($user, $resource));
    }

    /**
     * @param list<array<string, mixed>> $resources
     *
     * @return list<int>
     */
    public function visibleResourceIds(UserGrants $user, array $resources): array
    {
        $ids = [];

        foreach ($resources as $resource) {
            if ($this->canAccessResource($user, $resource)) {
                $ids[] = (int) $resource['id'];
            }
        }

        return $ids;
    }
}
