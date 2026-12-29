<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Security;

use Contao\BackendUser;
use Contao\StringUtil;

/**
 * Planning rights of one back-office user (user and group fields merged by Contao).
 */
final readonly class UserGrants
{
    /**
     * @param list<int>    $plannings
     * @param list<int>    $resources
     * @param list<string> $bookingActions  view|confirm|refuse|cancel|edit|delete
     * @param list<string> $planningActions create|edit|delete
     */
    public function __construct(
        public bool $isAdmin,
        public int $userId,
        public array $plannings,
        public array $resources,
        public bool $ownResources,
        public array $bookingActions,
        public array $planningActions,
    ) {
    }

    public static function fromBackendUser(BackendUser $user): self
    {
        $resources = array_map('strval', StringUtil::deserialize($user->__get('wem_planning_resources'), true));

        return new self(
            (bool) $user->isAdmin,
            (int) $user->id,
            array_map('intval', StringUtil::deserialize($user->__get('wem_planning_plannings'), true)),
            array_values(array_map('intval', array_filter($resources, static fn (string $r): bool => ctype_digit($r)))),
            \in_array('own', $resources, true),
            array_map('strval', StringUtil::deserialize($user->__get('wem_planning_bookingp'), true)),
            array_map('strval', StringUtil::deserialize($user->__get('wem_planning_planningp'), true)),
        );
    }
}
