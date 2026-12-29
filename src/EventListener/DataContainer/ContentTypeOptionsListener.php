<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\EventListener\DataContainer;

use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;
use Contao\DataContainer;
use Doctrine\DBAL\Connection;

class ContentTypeOptionsListener
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Booking types of the planning chosen on the content element.
     *
     * @return array<int, string>
     */
    #[AsCallback(table: 'tl_content', target: 'fields.wem_planning_type.options')]
    public function __invoke(DataContainer $dc): array
    {
        $planningId = (int) ($dc->getCurrentRecord()['wem_planning'] ?? 0);

        return array_map('strval', $this->connection->fetchAllKeyValue('SELECT id, title FROM tl_wem_planning_type WHERE pid = ? ORDER BY sorting', [$planningId]));
    }
}
