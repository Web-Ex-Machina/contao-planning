<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Notification;

use Contao\Config;
use Symfony\Contracts\Translation\TranslatorInterface;
use WEM\PlanningBundle\Booking\BookingStatus;
use WEM\PlanningBundle\Booking\BookingToken;
use WEM\PlanningBundle\Repository\PlanningRepository;
use WEM\PlanningBundle\Repository\ResourceRepository;
use WEM\PlanningBundle\Util\TimeZoneProvider;

/**
 * Notification tokens of a booking.
 */
class BookingTokens
{
    public function __construct(
        private readonly PlanningRepository $plannings,
        private readonly ResourceRepository $resources,
        private readonly TranslatorInterface $translator,
        private readonly TimeZoneProvider $timeZone,
        private readonly ManageUrlGenerator $manageUrls,
        private readonly BookingToken $tokens,
        private readonly string|null $dateFormat = null,
        private readonly string|null $timeFormat = null,
    ) {
    }

    /**
     * @param array<string, mixed> $booking
     *
     * @return array<string, string>
     */
    public function build(array $booking): array
    {
        $planning = $this->plannings->find((int) $booking['pid']) ?? [];
        $type = $this->plannings->findType((int) $booking['type']) ?? [];
        $resource = $this->resources->find((int) $booking['resource']) ?? [];

        $tz = $this->timeZone->get();
        $start = (new \DateTimeImmutable('@'.$booking['start']))->setTimezone($tz);
        $end = (new \DateTimeImmutable('@'.$booking['end']))->setTimezone($tz);
        $dateFormat = $this->dateFormat ?? (string) Config::get('dateFormat');
        $timeFormat = $this->timeFormat ?? (string) Config::get('timeFormat');

        $manageUrl = '';

        if (BookingStatus::from((string) $booking['status'])->isOpen() && !empty($booking['tokenNonce']) && !empty($planning['manageJumpTo'])) {
            $manageUrl = $this->manageUrls->generate((int) $planning['manageJumpTo'], $this->tokens->forBooking((int) $booking['id'], (string) $booking['tokenNonce']));
        }

        return [
            'booking_id' => (string) $booking['id'],
            'booking_date' => $start->format($dateFormat),
            'booking_start' => $start->format($timeFormat),
            'booking_end' => $end->format($timeFormat),
            'booking_status' => $this->translator->trans('tl_wem_planning_booking.statuses.'.$booking['status'], [], 'contao_tl_wem_planning_booking'),
            'booking_firstname' => (string) $booking['firstname'],
            'booking_lastname' => (string) $booking['lastname'],
            'booking_email' => (string) $booking['email'],
            'booking_phone' => (string) $booking['phone'],
            'booking_message' => (string) $booking['message'],
            'type_title' => (string) ($type['title'] ?? ''),
            'resource_name' => (string) ($resource['name'] ?? ''),
            'resource_email' => (string) ($resource['email'] ?? ''),
            'planning_title' => (string) ($planning['title'] ?? ''),
            'staff_email' => (string) ($planning['staffEmail'] ?? ''),
            'manage_url' => $manageUrl,
        ];
    }
}
