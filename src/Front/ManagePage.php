<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Front;

use Symfony\Component\HttpFoundation\Request;
use WEM\PlanningBundle\Booking\Actor;
use WEM\PlanningBundle\Booking\BookingService;
use WEM\PlanningBundle\Booking\BookingStatus;
use WEM\PlanningBundle\Booking\BookingToken;
use WEM\PlanningBundle\Booking\Exception\SlotTakenException;
use WEM\PlanningBundle\Booking\Exception\TransitionNotAllowedException;
use WEM\PlanningBundle\Repository\BookingRepository;
use WEM\PlanningBundle\Repository\PlanningRepository;
use WEM\PlanningBundle\Repository\ResourceRepository;
use WEM\PlanningBundle\Util\TimeZoneProvider;

/**
 * Logic of the "planning_manage" element: the visitor's personal link.
 */
class ManagePage
{
    public const FORM_ID = 'wem_planning_manage';

    public function __construct(
        private readonly PlanningRepository $plannings,
        private readonly ResourceRepository $resources,
        private readonly BookingRepository $bookings,
        private readonly SlotBrowser $slotBrowser,
        private readonly BookingService $bookingService,
        private readonly BookingToken $tokens,
        private readonly TimeZoneProvider $timeZone,
    ) {
    }

    public function handle(Request $request, \DateTimeImmutable $now): PageView
    {
        $token = $request->query->all()['booking'] ?? null;
        $booking = \is_string($token) && '' !== $token ? $this->bookings->findByTokenHash($this->tokens->hash($token)) : null;

        if (null === $booking || !BookingStatus::from((string) $booking['status'])->isOpen() || $now->getTimestamp() >= (int) $booking['start']) {
            return new PageView('invalid', status: 404);
        }

        $base = ['booking' => $token];
        $canChange = $this->canChange($booking, $now);

        if ($request->isMethod('POST') && self::FORM_ID === $request->request->get('FORM_SUBMIT')) {
            return $this->post($request, $booking, $base, $now);
        }

        if (!$canChange) {
            return $this->summary($booking, $base, false, $request->query->has('moved') ? 'moved' : null);
        }

        if ('cancel' === $request->query->get('confirm')) {
            return new PageView('cancel_confirm', $this->context($booking, $base) + ['backUrl' => SlotBrowser::url($base)]);
        }

        if ($request->query->has('move')) {
            return $this->move($request, $booking, $base + ['move' => '1'], $now);
        }

        return $this->summary($booking, $base, true, $request->query->has('moved') ? 'moved' : null);
    }

    /**
     * @param array<string, mixed>  $booking
     * @param array<string, string> $base
     */
    private function post(Request $request, array $booking, array $base, \DateTimeImmutable $now): PageView
    {
        $id = (int) $booking['id'];

        try {
            switch ($request->request->get('action')) {
                case 'cancel':
                    $this->bookingService->cancel($id, Actor::Visitor, $now);

                    return new PageView('cancelled', $this->context($booking, $base));

                case 'move':
                    $start = $this->slotBrowser->parseSlot((string) $request->request->get('slot'));

                    if (null === $start) {
                        throw new SlotTakenException('Invalid slot.');
                    }

                    $this->bookingService->move($id, $start, Actor::Visitor, $now);

                    return new PageView('redirect', redirect: SlotBrowser::url($base + ['moved' => '1']));
            }
        } catch (SlotTakenException) {
            $slot = (string) $request->request->get('slot');
            $day = preg_match('/^\d{4}-\d{2}-\d{2}/', $slot, $m) ? $m[0] : (new \DateTimeImmutable('@'.$booking['start']))->setTimezone($this->timeZone->get())->format('Y-m-d');

            return $this->moveSlots($booking, $base + ['move' => '1'], $day, $now, 'slot_taken');
        } catch (TransitionNotAllowedException) {
            return $this->summary($booking, $base, false, null, 'too_late');
        }

        return $this->summary($booking, $base, $this->canChange($booking, $now));
    }

    /**
     * @param array<string, mixed>  $booking
     * @param array<string, string> $base
     */
    private function move(Request $request, array $booking, array $base, \DateTimeImmutable $now): PageView
    {
        $query = $request->query->all();
        $flow = (new BookingFlow())->resolve($query, [['id' => $booking['type']]], [['id' => $booking['resource']]], null);

        if (null === $flow->day) {
            return new PageView('move_day', [
                'week' => $this->slotBrowser->week((int) $booking['pid'], (int) $booking['type'], [(int) $booking['resource']], $flow->week, $now, $base, (int) $booking['id']),
                'backUrl' => SlotBrowser::url(['booking' => $base['booking']]),
            ] + $this->context($booking, $base));
        }

        if (null === $flow->slot) {
            return $this->moveSlots($booking, $base, $flow->day, $now, null);
        }

        $start = $this->slotBrowser->parseSlot($flow->slot);

        if (null === $start || !$this->slotBrowser->isOffered((int) $booking['pid'], (int) $booking['type'], [(int) $booking['resource']], $start, $now, (int) $booking['id'])) {
            return $this->moveSlots($booking, $base, $flow->day, $now, 'slot_taken');
        }

        return new PageView('move_confirm', [
            'newDate' => $start->format('Y-m-d'),
            'newTime' => $start->format('H:i'),
            'slot' => $flow->slot,
            'backUrl' => SlotBrowser::url($base + ['day' => $flow->day]),
        ] + $this->context($booking, $base));
    }

    /**
     * @param array<string, mixed>  $booking
     * @param array<string, string> $base
     */
    private function moveSlots(array $booking, array $base, string $day, \DateTimeImmutable $now, string|null $error): PageView
    {
        return new PageView('move_slot', [
            'day' => $day,
            'slots' => $this->slotBrowser->day((int) $booking['pid'], (int) $booking['type'], [(int) $booking['resource']], $day, $now, $base + ['day' => $day], (int) $booking['id']),
            'error' => $error,
            'backUrl' => SlotBrowser::url($base),
        ] + $this->context($booking, $base));
    }

    /**
     * @param array<string, mixed>  $booking
     * @param array<string, string> $base
     */
    private function summary(array $booking, array $base, bool $canChange, string|null $message = null, string|null $error = null): PageView
    {
        return new PageView('summary', [
            'canChange' => $canChange,
            'moveUrl' => $canChange ? SlotBrowser::url($base + ['move' => '1']) : null,
            'cancelUrl' => $canChange ? SlotBrowser::url($base + ['confirm' => 'cancel']) : null,
            'message' => $message,
            'error' => $error,
        ] + $this->context($booking, $base));
    }

    /**
     * @param array<string, mixed>  $booking
     * @param array<string, string> $base
     *
     * @return array<string, mixed>
     */
    private function context(array $booking, array $base): array
    {
        $start = (new \DateTimeImmutable('@'.$booking['start']))->setTimezone($this->timeZone->get());

        return [
            'summary' => [
                'type' => (string) ($this->plannings->findType((int) $booking['type'])['title'] ?? ''),
                'resource' => (string) ($this->resources->find((int) $booking['resource'])['name'] ?? ''),
                'date' => $start->format('Y-m-d'),
                'time' => $start->format('H:i'),
                'status' => (string) $booking['status'],
            ],
            'formId' => self::FORM_ID,
            'action' => SlotBrowser::url($base),
        ];
    }

    /**
     * @param array<string, mixed> $booking
     */
    private function canChange(array $booking, \DateTimeImmutable $now): bool
    {
        $changeUntil = (int) ($this->plannings->find((int) $booking['pid'])['changeUntil'] ?? 0);

        return $changeUntil > 0 && $now->getTimestamp() < (int) $booking['start'] - $changeUntil * 3600;
    }
}
