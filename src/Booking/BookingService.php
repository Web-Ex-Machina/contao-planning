<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Booking;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DeadlockException;
use Doctrine\DBAL\Exception\LockWaitTimeoutException;
use Psr\EventDispatcher\EventDispatcherInterface;
use WEM\PlanningBundle\Availability\AvailabilityCalculator;
use WEM\PlanningBundle\Availability\ScheduleLoader;
use WEM\PlanningBundle\Availability\TimeRange;
use WEM\PlanningBundle\Booking\Event\BookingChangedEvent;
use WEM\PlanningBundle\Booking\Exception\SlotTakenException;
use WEM\PlanningBundle\Booking\Exception\TransitionNotAllowedException;
use WEM\PlanningBundle\Repository\BookingRepository;
use WEM\PlanningBundle\Repository\PlanningRepository;
use WEM\PlanningBundle\Repository\ResourceRepository;
use WEM\PlanningBundle\Util\TimeZoneProvider;

/**
 * Owns every booking status change. Slot checks run under a row lock on the resource.
 */
class BookingService
{
    public function __construct(
        private readonly Connection $connection,
        private readonly PlanningRepository $plannings,
        private readonly ResourceRepository $resources,
        private readonly BookingRepository $bookings,
        private readonly ScheduleLoader $scheduleLoader,
        private readonly AvailabilityCalculator $calculator,
        private readonly BookingToken $tokens,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly TimeZoneProvider $timeZone,
    ) {
    }

    /**
     * @return array{id: int, token: string}
     */
    public function book(BookingRequest $request, \DateTimeImmutable $now): array
    {
        $planning = $this->plannings->find($request->planningId);
        $type = $this->plannings->findType($request->typeId);

        if (!$planning || !$planning['published'] || !$type || !$type['published'] || (int) $type['pid'] !== $request->planningId) {
            throw new SlotTakenException('Planning or booking type not available.');
        }

        $candidates = array_map(static fn (array $r): int => (int) $r['id'], $this->resources->findForType($request->planningId, $request->typeId));

        if (null !== $request->resourceId) {
            if (!\in_array($request->resourceId, $candidates, true)) {
                throw new SlotTakenException('Resource not available for this booking type.');
            }

            $candidates = [$request->resourceId];
        }

        sort($candidates);

        $result = $this->transactional(
            function () use ($request, $candidates, $type, $now): array {
                foreach ($candidates as $id) {
                    $this->resources->lockForUpdate($id);
                }

                $rules = $this->plannings->getRules($request->planningId, $this->timeZone->get());
                $typeRules = $this->plannings->getTypeRules($request->typeId);
                $schedules = $this->scheduleLoader->load($request->planningId, $request->typeId, $candidates, $this->window($request->start, $typeRules->duration));
                $slots = $this->calculator->compute($rules, $typeRules, $schedules, $request->start, $request->start->modify('+1 second'), $now);
                $resourceId = $this->calculator->firstFreeResource($slots, $request->start) ?? throw new SlotTakenException('Slot not available.');

                $status = $type['autoConfirm'] ? BookingStatus::Confirmed : BookingStatus::Pending;
                $nonce = $this->tokens->newNonce();

                $id = $this->bookings->insert([
                    'pid' => $request->planningId,
                    'type' => $request->typeId,
                    'resource' => $resourceId,
                    'start' => $request->start->getTimestamp(),
                    'end' => $request->start->getTimestamp() + $typeRules->duration * 60,
                    'status' => $status->value,
                    'firstname' => $request->firstname,
                    'lastname' => $request->lastname,
                    'email' => $request->email,
                    'phone' => $request->phone,
                    'message' => $request->message,
                    'tokenNonce' => $nonce,
                    'createdAt' => $now->getTimestamp(),
                    'history' => serialize([$this->historyEntry($now, null, $status, Actor::Visitor)]),
                ]);

                $token = $this->tokens->forBooking($id, $nonce);
                $this->bookings->update($id, ['tokenHash' => $this->tokens->hash($token)]);

                return ['id' => $id, 'token' => $token];
            },
        );

        $this->dispatcher->dispatch(new BookingChangedEvent($result['id'], 'booked'));

        return $result;
    }

    public function move(int $id, \DateTimeImmutable $newStart, Actor $by, \DateTimeImmutable $now, bool $force = false): void
    {
        $booking = $this->load($id);
        $this->assertVisitorWindow($booking, $by, $now);

        if ($force && Actor::Staff !== $by) {
            throw new TransitionNotAllowedException('Only staff can force a slot.');
        }

        $this->transactional(
            function () use ($booking, $newStart, $now, $by, $force): void {
                $resourceId = (int) $booking['resource'];
                $this->resources->lockForUpdate($resourceId);

                $planningId = (int) $booking['pid'];
                $typeId = (int) $booking['type'];
                $typeRules = $this->plannings->getTypeRules($typeId);

                if (!$force) {
                    $rules = $this->plannings->getRules($planningId, $this->timeZone->get());
                    $schedules = $this->scheduleLoader->load($planningId, $typeId, [$resourceId], $this->window($newStart, $typeRules->duration), (int) $booking['id']);

                    if (!$this->calculator->isAvailable($rules, $typeRules, $schedules, $now, $resourceId, $newStart)) {
                        throw new SlotTakenException('Slot not available.');
                    }
                }

                $type = $this->plannings->findType($typeId);
                $to = $type && $type['autoConfirm'] ? BookingStatus::Confirmed : BookingStatus::Pending;

                $this->write($booking, $to, $by, $now, [
                    'start' => $newStart->getTimestamp(),
                    'end' => $newStart->getTimestamp() + $typeRules->duration * 60,
                    'reminderSentAt' => 0,
                ]);
            },
        );

        $this->dispatcher->dispatch(new BookingChangedEvent($id, 'moved'));
    }

    public function confirm(int $id, \DateTimeImmutable $now): void
    {
        $booking = $this->load($id);

        if ($now->getTimestamp() >= (int) $booking['start']) {
            throw new TransitionNotAllowedException('Booking has already started.');
        }

        if (BookingStatus::Pending !== BookingStatus::from($booking['status'])) {
            throw new TransitionNotAllowedException('Only pending bookings can be confirmed.');
        }

        $this->change($booking, BookingStatus::Confirmed, Actor::Staff, $now, 'confirmed');
    }

    public function refuse(int $id, \DateTimeImmutable $now): void
    {
        $this->change($this->load($id), BookingStatus::Refused, Actor::Staff, $now, 'refused', closeLink: true);
    }

    public function cancel(int $id, Actor $by, \DateTimeImmutable $now): void
    {
        $booking = $this->load($id);
        $this->assertVisitorWindow($booking, $by, $now);

        $this->change($booking, BookingStatus::Cancelled, $by, $now, 'cancelled', closeLink: true);
    }

    public function expire(int $id, \DateTimeImmutable|null $now = null): void
    {
        $this->change($this->load($id), BookingStatus::Expired, Actor::System, $now ?? new \DateTimeImmutable(), 'expired', closeLink: true);
    }

    /**
     * @param array<string, mixed> $booking
     */
    private function change(array $booking, BookingStatus $to, Actor $by, \DateTimeImmutable $now, string $event, bool $closeLink = false): void
    {
        $extra = $closeLink ? ['tokenHash' => null, 'tokenNonce' => null] : [];
        $this->write($booking, $to, $by, $now, $extra);

        $this->dispatcher->dispatch(new BookingChangedEvent((int) $booking['id'], $event));
    }

    /**
     * @param array<string, mixed> $booking
     * @param array<string, mixed> $extra
     */
    private function write(array $booking, BookingStatus $to, Actor $by, \DateTimeImmutable $now, array $extra): void
    {
        $from = BookingStatus::from($booking['status']);

        if (!$from->canTransitionTo($to)) {
            throw new TransitionNotAllowedException(\sprintf('Cannot go from %s to %s.', $from->value, $to->value));
        }

        $history = unserialize((string) $booking['history'], ['allowed_classes' => false]);
        $history = \is_array($history) ? $history : [];
        $history[] = $this->historyEntry($now, $from, $to, $by);

        // Conditional on the status we decided from: a change made meanwhile (visitor vs
        // staff) wins.
        if (!$this->bookings->updateIfStatus((int) $booking['id'], $from->value, ['status' => $to->value, 'history' => serialize($history)] + $extra)) {
            throw new TransitionNotAllowedException('Booking changed meanwhile.');
        }
    }

    /**
     * @param array<string, mixed> $booking
     */
    private function assertVisitorWindow(array $booking, Actor $by, \DateTimeImmutable $now): void
    {
        if (Actor::Visitor !== $by) {
            return;
        }

        $changeUntil = (int) ($this->plannings->find((int) $booking['pid'])['changeUntil'] ?? 0);

        if (0 === $changeUntil || $now->getTimestamp() >= (int) $booking['start'] - $changeUntil * 3600) {
            throw new TransitionNotAllowedException('Too late to change this booking.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function load(int $id): array
    {
        return $this->bookings->find($id) ?? throw new \OutOfBoundsException(\sprintf('Booking %d not found.', $id));
    }

    private function window(\DateTimeImmutable $start, int $duration): TimeRange
    {
        return new TimeRange($start, $start->modify(\sprintf('+%d minutes', $duration)));
    }

    /**
     * @return array{at: int, from: string|null, to: string, actor: string}
     */
    private function historyEntry(\DateTimeImmutable $now, BookingStatus|null $from, BookingStatus $to, Actor $by): array
    {
        return ['at' => $now->getTimestamp(), 'from' => $from?->value, 'to' => $to->value, 'actor' => $by->value];
    }

    /**
     * @template T
     *
     * @param \Closure(): T $work
     *
     * @return T
     */
    private function transactional(\Closure $work): mixed
    {
        try {
            return $this->connection->transactional($work);
        } catch (LockWaitTimeoutException|DeadlockException $e) {
            throw new SlotTakenException('Slot is being booked by someone else.', 0, $e);
        }
    }
}
