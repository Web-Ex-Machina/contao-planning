<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Repository;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

class BookingRepository
{
    /**
     * Statuses that hold a slot.
     */
    public const BLOCKING = ['awaiting_payment', 'pending', 'confirmed'];

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @param array<string, mixed> $row
     */
    public function insert(array $row): int
    {
        $this->connection->insert('tl_wem_planning_booking', $row + ['tstamp' => time()]);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * @param array<string, mixed> $row
     */
    public function update(int $id, array $row): void
    {
        $this->connection->update('tl_wem_planning_booking', $row + ['tstamp' => time()], ['id' => $id]);
    }

    /**
     * Updates only if the status is still $expectedStatus. Returns false when it
     * changed meanwhile.
     *
     * @param array<string, mixed> $row
     */
    public function updateIfStatus(int $id, string $expectedStatus, array $row): bool
    {
        return 1 === (int) $this->connection->update('tl_wem_planning_booking', $row + ['tstamp' => time()], ['id' => $id, 'status' => $expectedStatus]);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $id): array|null
    {
        return $this->connection->fetchAssociative('SELECT * FROM tl_wem_planning_booking WHERE id = ?', [$id]) ?: null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByTokenHash(string $hash): array|null
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM tl_wem_planning_booking WHERE tokenHash = ?', [$hash]) ?: null;

        return null !== $row && hash_equals((string) $row['tokenHash'], $hash) ? $row : null;
    }

    /**
     * Bookings holding the resource between $from and $to, in any planning, with
     * their type buffers.
     *
     * @return list<array<string, mixed>>
     */
    public function findBlocking(int $resourceId, int $from, int $to, int|null $ignoreId = null): array
    {
        return $this->connection->fetchAllAssociative(
            'SELECT b.id, b.start, b.end, COALESCE(t.bufferBefore, 0) AS bufferBefore, COALESCE(t.bufferAfter, 0) AS bufferAfter
             FROM tl_wem_planning_booking b LEFT JOIN tl_wem_planning_type t ON t.id = b.type
             WHERE b.resource = ? AND b.status IN (?) AND b.start < ? AND b.end > ? AND b.id != ?
             ORDER BY b.start',
            [$resourceId, self::BLOCKING, $to, $from, $ignoreId ?? 0],
            [ParameterType::INTEGER, ArrayParameterType::STRING, ParameterType::INTEGER, ParameterType::INTEGER, ParameterType::INTEGER],
        );
    }

    /**
     * Confirmed bookings whose reminder is due at $now.
     *
     * @return list<array<string, mixed>>
     */
    public function findDueReminders(int $now): array
    {
        return $this->connection->fetchAllAssociative(
            "SELECT b.* FROM tl_wem_planning_booking b JOIN tl_wem_planning p ON p.id = b.pid
             WHERE b.status = 'confirmed' AND b.reminderSentAt = 0 AND p.reminderBefore > 0
               AND b.start > ? AND b.start - p.reminderBefore * 3600 <= ?",
            [$now, $now],
        );
    }

    /**
     * Pending bookings past their planning's expiry delay, or whose start has passed.
     *
     * @return list<array<string, mixed>>
     */
    public function findToExpire(int $now): array
    {
        return $this->connection->fetchAllAssociative(
            "SELECT b.* FROM tl_wem_planning_booking b JOIN tl_wem_planning p ON p.id = b.pid
             WHERE b.status = 'pending'
               AND (b.start <= ? OR (p.expireAfter > 0 AND b.createdAt + p.expireAfter * 3600 <= ?))",
            [$now, $now],
        );
    }
}
