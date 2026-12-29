<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Repository;

use Doctrine\DBAL\Connection;
use WEM\PlanningBundle\Availability\BookingTypeRules;
use WEM\PlanningBundle\Availability\PlanningRules;

class PlanningRepository
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $id): array|null
    {
        return $this->connection->fetchAssociative('SELECT * FROM tl_wem_planning WHERE id = ?', [$id]) ?: null;
    }

    public function getRules(int $id, \DateTimeZone $timeZone): PlanningRules
    {
        $row = $this->find($id) ?? throw new \OutOfBoundsException(\sprintf('Planning %d not found.', $id));

        return new PlanningRules($id, max(5, (int) $row['slotStep']), (int) $row['minNotice'], (int) $row['maxAhead'], $timeZone);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findType(int $typeId): array|null
    {
        return $this->connection->fetchAssociative('SELECT * FROM tl_wem_planning_type WHERE id = ?', [$typeId]) ?: null;
    }

    public function getTypeRules(int $typeId): BookingTypeRules
    {
        $row = $this->findType($typeId) ?? throw new \OutOfBoundsException(\sprintf('Booking type %d not found.', $typeId));

        return new BookingTypeRules((int) $row['duration'], (int) $row['bufferBefore'], (int) $row['bufferAfter']);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function findPublishedTypes(int $planningId): array
    {
        return $this->connection->fetchAllAssociative('SELECT * FROM tl_wem_planning_type WHERE pid = ? AND published = 1 ORDER BY sorting', [$planningId]);
    }
}
