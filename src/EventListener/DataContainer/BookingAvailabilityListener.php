<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\EventListener\DataContainer;

use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;
use Contao\DataContainer;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Translation\TranslatorInterface;
use WEM\PlanningBundle\Availability\AvailabilityCalculator;
use WEM\PlanningBundle\Availability\PlanningRules;
use WEM\PlanningBundle\Availability\ScheduleLoader;
use WEM\PlanningBundle\Availability\TimeRange;
use WEM\PlanningBundle\Repository\BookingRepository;
use WEM\PlanningBundle\Repository\PlanningRepository;
use WEM\PlanningBundle\Util\TimeZoneProvider;

/**
 * Staff editing a booking: the new time must be free (opening hours, closures,
 * other bookings) unless "force" is ticked. Notice, horizon and slot step do not
 * apply here.
 */
class BookingAvailabilityListener
{
    public function __construct(
        private readonly PlanningRepository $plannings,
        private readonly BookingRepository $bookings,
        private readonly ScheduleLoader $scheduleLoader,
        private readonly AvailabilityCalculator $calculator,
        private readonly TimeZoneProvider $timeZone,
        private readonly RequestStack $requestStack,
        private readonly TranslatorInterface $translator,
        private readonly Connection $connection,
    ) {
    }

    #[AsCallback(table: 'tl_wem_planning_booking', target: 'fields.start.save')]
    public function checkStart(mixed $value, DataContainer $dc): mixed
    {
        $post = $this->requestStack->getCurrentRequest()?->request;

        if ('1' === $post?->get('forceSlot')) {
            return $value;
        }

        $record = $dc->getCurrentRecord() ?? [];
        $resourceId = (int) ($post?->get('resource') ?? $record['resource'] ?? 0);
        $typeId = (int) ($post?->get('type') ?? $record['type'] ?? 0);
        $planningId = (int) ($record['pid'] ?? 0);
        $start = (new \DateTimeImmutable('@'.(int) $value))->setTimezone($this->timeZone->get());

        $type = $this->plannings->getTypeRules($typeId);
        $rules = new PlanningRules($planningId, 1, 0, 36500, $this->timeZone->get());
        $schedules = $this->scheduleLoader->load($planningId, $typeId, [$resourceId], new TimeRange($start, $start->modify(\sprintf('+%d minutes', $type->duration))), (int) ($record['id'] ?? 0));

        if (!$this->calculator->isAvailable($rules, $type, $schedules, $start, $resourceId, $start)) {
            throw new \RuntimeException($this->translator->trans('MSC.wem_planning.be.slotTaken', [], 'contao_default'));
        }

        return $value;
    }

    /**
     * "Force" is a one-time switch, never stored.
     */
    #[AsCallback(table: 'tl_wem_planning_booking', target: 'fields.forceSlot.save')]
    public function forceSlot(): string
    {
        return '';
    }

    #[AsCallback(table: 'tl_wem_planning_booking', target: 'config.onsubmit')]
    public function updateEnd(DataContainer $dc): void
    {
        $booking = $this->bookings->find((int) $dc->id);

        if (null !== $booking) {
            $duration = $this->plannings->getTypeRules((int) $booking['type'])->duration;
            $this->connection->update('tl_wem_planning_booking', ['end' => (int) $booking['start'] + $duration * 60], ['id' => (int) $booking['id']]);
        }
    }
}
