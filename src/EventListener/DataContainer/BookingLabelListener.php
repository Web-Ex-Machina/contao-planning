<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\EventListener\DataContainer;

use Contao\Config;
use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;
use Contao\DataContainer;
use Contao\StringUtil;
use Symfony\Contracts\Translation\TranslatorInterface;
use WEM\PlanningBundle\Util\TimeZoneProvider;

/**
 * Bookings list label. Names come raw from anonymous visitors: escape them here,
 * Contao does not escape list labels.
 */
#[AsCallback(table: 'tl_wem_planning_booking', target: 'list.label.label')]
class BookingLabelListener
{
    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly TimeZoneProvider $timeZone,
        private readonly string|null $datimFormat = null,
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    public function __invoke(array $row, string $label, DataContainer $dc): string
    {
        $start = (new \DateTimeImmutable('@'.(int) $row['start']))->setTimezone($this->timeZone->get());
        $status = (string) $row['status'];

        return \sprintf(
            '%s – %s %s <span class="label-info planning-status planning-status--%s">[%s]</span>',
            $start->format($this->datimFormat ?? (string) Config::get('datimFormat')),
            StringUtil::specialchars((string) $row['lastname']),
            StringUtil::specialchars((string) $row['firstname']),
            StringUtil::specialchars($status),
            StringUtil::specialchars($this->translator->trans('tl_wem_planning_booking.statuses.'.$status, [], 'contao_tl_wem_planning_booking')),
        );
    }
}
