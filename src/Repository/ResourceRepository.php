<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Repository;

use Contao\StringUtil;
use Doctrine\DBAL\Connection;

class ResourceRepository
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $id): array|null
    {
        return $this->connection->fetchAssociative('SELECT * FROM tl_wem_planning_resource WHERE id = ?', [$id]) ?: null;
    }

    /**
     * Published resources of the planning that the booking type allows, by sorting.
     *
     * @return list<array<string, mixed>>
     */
    public function findForType(int $planningId, int $typeId): array
    {
        $allowed = StringUtil::deserialize($this->connection->fetchOne('SELECT resources FROM tl_wem_planning_type WHERE id = ? AND pid = ?', [$typeId, $planningId]), true);
        $allowed = array_map('intval', $allowed);
        $result = [];

        foreach ($this->connection->fetchAllAssociative('SELECT * FROM tl_wem_planning_resource WHERE published = 1 ORDER BY sorting, id') as $row) {
            $plannings = array_map('intval', StringUtil::deserialize($row['plannings'], true));

            if (\in_array($planningId, $plannings, true) && \in_array((int) $row['id'], $allowed, true)) {
                $result[] = $row;
            }
        }

        return $result;
    }

    /**
     * Must run inside a transaction: serializes bookings on this resource across plannings.
     */
    public function lockForUpdate(int $resourceId): void
    {
        $this->connection->fetchOne('SELECT id FROM tl_wem_planning_resource WHERE id = ? FOR UPDATE', [$resourceId]);
    }
}
