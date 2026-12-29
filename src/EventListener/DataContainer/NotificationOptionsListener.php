<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\EventListener\DataContainer;

use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;
use Terminal42\NotificationCenterBundle\NotificationCenter;
use WEM\PlanningBundle\Notification\PlanningNotificationType;

class NotificationOptionsListener
{
    public function __construct(private readonly NotificationCenter $notificationCenter)
    {
    }

    /**
     * @return array<int, string>
     */
    #[AsCallback(table: 'tl_wem_planning', target: 'fields.nc_booked.options')]
    #[AsCallback(table: 'tl_wem_planning', target: 'fields.nc_confirmed.options')]
    #[AsCallback(table: 'tl_wem_planning', target: 'fields.nc_refused.options')]
    #[AsCallback(table: 'tl_wem_planning', target: 'fields.nc_moved.options')]
    #[AsCallback(table: 'tl_wem_planning', target: 'fields.nc_cancelled.options')]
    #[AsCallback(table: 'tl_wem_planning', target: 'fields.nc_expired.options')]
    #[AsCallback(table: 'tl_wem_planning', target: 'fields.nc_reminder.options')]
    public function __invoke(): array
    {
        return $this->notificationCenter->getNotificationsForNotificationType(PlanningNotificationType::NAME);
    }
}
