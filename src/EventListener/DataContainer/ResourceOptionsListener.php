<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\EventListener\DataContainer;

use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;
use Contao\DataContainer;
use Contao\StringUtil;
use Doctrine\DBAL\Connection;

/**
 * Resource choices limited to the resources of one planning.
 */
class ResourceOptionsListener
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return array<int, string>
     */
    #[AsCallback(table: 'tl_wem_planning_type', target: 'fields.resources.options')]
    #[AsCallback(table: 'tl_wem_planning_booking', target: 'fields.resource.options')]
    public function forParentPlanning(DataContainer $dc): array
    {
        return $this->forPlanning((int) ($dc->getCurrentRecord()['pid'] ?? 0));
    }

    /**
     * @return array<int, string>
     */
    #[AsCallback(table: 'tl_wem_planning_closure', target: 'fields.resource.options')]
    public function forClosure(DataContainer $dc): array
    {
        $planningId = (int) ($dc->getCurrentRecord()['planning'] ?? 0);

        return 0 === $planningId ? $this->all() : $this->forPlanning($planningId);
    }

    /**
     * @return array<int, string>
     */
    public function forPlanning(int $planningId): array
    {
        $options = [];

        foreach ($this->connection->fetchAllAssociative('SELECT id, name, plannings FROM tl_wem_planning_resource ORDER BY sorting') as $row) {
            if (\in_array((string) $planningId, array_map('strval', StringUtil::deserialize($row['plannings'], true)), true)) {
                $options[(int) $row['id']] = (string) $row['name'];
            }
        }

        return $options;
    }

    /**
     * @return array<int, string>
     */
    private function all(): array
    {
        return array_map('strval', $this->connection->fetchAllKeyValue('SELECT id, name FROM tl_wem_planning_resource ORDER BY sorting'));
    }
}
