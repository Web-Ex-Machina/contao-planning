<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Front;

use Symfony\Component\HttpFoundation\Request;
use WEM\PlanningBundle\Availability\AvailabilityCalculator;
use WEM\PlanningBundle\Availability\ScheduleLoader;
use WEM\PlanningBundle\Availability\Slot;
use WEM\PlanningBundle\Availability\TimeRange;
use WEM\PlanningBundle\Booking\BookingRequest;
use WEM\PlanningBundle\Booking\BookingService;
use WEM\PlanningBundle\Booking\BookingToken;
use WEM\PlanningBundle\Booking\Exception\SlotTakenException;
use WEM\PlanningBundle\Repository\BookingRepository;
use WEM\PlanningBundle\Repository\PlanningRepository;
use WEM\PlanningBundle\Repository\ResourceRepository;
use WEM\PlanningBundle\Util\TimeZoneProvider;

/**
 * Logic of the "planning_booking" element. The controller only renders what
 * this returns.
 */
class BookingPage
{
    public const FORM_ID = 'wem_planning_booking';

    public function __construct(
        private readonly PlanningRepository $plannings,
        private readonly ResourceRepository $resources,
        private readonly BookingRepository $bookings,
        private readonly ScheduleLoader $scheduleLoader,
        private readonly AvailabilityCalculator $calculator,
        private readonly BookingService $bookingService,
        private readonly BookingToken $tokens,
        private readonly TimeZoneProvider $timeZone,
        private readonly BookingFlow $flow,
    ) {
    }

    public function handle(Request $request, int $planningId, int|null $fixedType, \DateTimeImmutable $now): PageView
    {
        $planning = $this->plannings->find($planningId);
        $types = $this->plannings->findPublishedTypes($planningId);

        if (!$planning || !$planning['published'] || [] === $types) {
            return new PageView('unavailable');
        }

        if (null !== ($done = $this->done($request, $planningId))) {
            return $done;
        }

        $query = $request->query->all();
        $state = $this->flow->resolve($query, $types, [], $fixedType);
        $resources = null === $state->typeId ? [] : $this->resources->findForType($planningId, $state->typeId);
        $state = $this->flow->resolve($query, $types, $resources, $fixedType);

        return match ($state->step) {
            'type' => new PageView('type', ['types' => array_map(fn (array $t): array => $this->typeData($t) + ['url' => $this->url(['type' => (string) $t['id']])], $types)]),
            'resource' => new PageView('resource', [
                'type' => $this->typeData($this->typeById($types, $state->typeId)),
                'resources' => array_map(fn (array $r): array => ['id' => (int) $r['id'], 'name' => (string) $r['name'], 'description' => (string) $r['description'], 'url' => $this->url(array_merge($state->query(), ['resource' => (string) $r['id']]))], $resources),
                'anyUrl' => \count($resources) > 1 ? $this->url(array_merge($state->query(), ['resource' => 'any'])) : null,
                'backUrl' => $state->typeFixed ? null : $this->url([]),
            ]),
            'day' => new PageView('day', ['week' => $this->week($planningId, $state, $resources, $now)] + $this->context($types, $resources, $state)),
            'slot' => $this->slotView($planningId, $state, $resources, $types, $now, null),
            'form' => $this->form($request, $planningId, $state, $resources, $types, $now),
        };
    }

    /**
     * @param list<array<string, mixed>> $resources
     * @param list<array<string, mixed>> $types
     */
    private function form(Request $request, int $planningId, FlowState $state, array $resources, array $types, \DateTimeImmutable $now): PageView
    {
        $start = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', (string) $state->slot, $this->timeZone->get());
        $offered = $start && \in_array($start->getTimestamp(), array_map(static fn (Slot $s): int => $s->start->getTimestamp(), $this->slots($planningId, $state, $resources, $start->setTime(0, 0), $start->setTime(0, 0)->modify('+1 day'), $now)), true);

        if (!$start || !$offered) {
            return $this->slotView($planningId, $state, $resources, $types, $now, 'slot_taken');
        }

        $values = ['firstname' => '', 'lastname' => '', 'email' => '', 'phone' => '', 'message' => '', 'consent' => false];
        $errors = [];

        if ($request->isMethod('POST') && self::FORM_ID === $request->request->get('FORM_SUBMIT')) {
            foreach (['firstname', 'lastname', 'email', 'phone', 'message'] as $field) {
                $values[$field] = trim((string) $request->request->get($field, ''));
            }

            $values['consent'] = (bool) $request->request->get('consent');
            $errors = $this->validate($values);

            if ([] === $errors) {
                try {
                    $result = $this->bookingService->book(new BookingRequest($planningId, (int) $state->typeId, $state->resourceId, $start, $values['firstname'], $values['lastname'], $values['email'], $values['phone'], $values['message']), $now);

                    return new PageView('redirect', redirect: $this->url(['done' => (string) $result['id'], 'k' => $this->doneKey($result['id'])]));
                } catch (SlotTakenException) {
                    return $this->slotView($planningId, $state, $resources, $types, $now, 'slot_taken');
                }
            }
        }

        return new PageView('form', [
            'summary' => $this->summary($start, $state, $resources, $types),
            'values' => $values,
            'errors' => $errors,
            'formId' => self::FORM_ID,
            'action' => $this->url($state->query()),
            'backUrl' => $this->url($state->query('slot')),
        ] + $this->context($types, $resources, $state));
    }

    /**
     * @param array{firstname: string, lastname: string, email: string, phone: string, message: string, consent: bool} $values
     *
     * @return array<string, string>
     */
    private function validate(array $values): array
    {
        $errors = [];

        foreach (['firstname', 'lastname'] as $field) {
            if ('' === $values[$field] || mb_strlen($values[$field]) > 255) {
                $errors[$field] = 'required';
            }
        }

        if (!filter_var($values['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($values['email']) > 255) {
            $errors['email'] = 'email';
        }

        if (mb_strlen($values['phone']) > 64 || ('' !== $values['phone'] && !preg_match('/^[0-9 +()\/.-]+$/', $values['phone']))) {
            $errors['phone'] = 'phone';
        }

        if (mb_strlen($values['message']) > 2000) {
            $errors['message'] = 'too_long';
        }

        if (!$values['consent']) {
            $errors['consent'] = 'consent';
        }

        return $errors;
    }

    /**
     * @param list<array<string, mixed>> $resources
     * @param list<array<string, mixed>> $types
     */
    private function slotView(int $planningId, FlowState $state, array $resources, array $types, \DateTimeImmutable $now, string|null $error): PageView
    {
        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $state->day, $this->timeZone->get());
        $slots = [];
        $seen = [];

        foreach ($this->slots($planningId, $state, $resources, $day, $day->modify('+1 day'), $now) as $slot) {
            $time = $slot->start->format('H:i');

            if (!isset($seen[$time])) {
                $seen[$time] = true;
                $slots[] = ['time' => $time, 'url' => $this->url(array_merge($state->query('slot'), ['slot' => $slot->start->format('Y-m-d\TH:i')]))];
            }
        }

        return new PageView('slot', [
            'day' => $day->format('Y-m-d'),
            'slots' => $slots,
            'error' => $error,
            'backUrl' => $this->url($state->query('day', 'slot')),
        ] + $this->context($types, $resources, $state));
    }

    /**
     * @param list<array<string, mixed>> $resources
     *
     * @return array<string, mixed>
     */
    private function week(int $planningId, FlowState $state, array $resources, \DateTimeImmutable $now): array
    {
        $tz = $this->timeZone->get();
        $local = $now->setTimezone($tz);
        $currentWeek = $local->setISODate((int) $local->format('o'), (int) $local->format('W'))->setTime(0, 0);
        $start = $currentWeek;

        if (null !== $state->week) {
            [$year, $week] = explode('-W', $state->week);
            $start = max($currentWeek, $local->setISODate((int) $year, (int) $week)->setTime(0, 0));
        }

        $end = $start->modify('+7 days');
        $rules = $this->plannings->getRules($planningId, $tz);
        $limit = $now->getTimestamp() + $rules->maxAheadDays * 86400;

        $counts = [];

        foreach ($this->slots($planningId, $state, $resources, $start, $end, $now) as $slot) {
            $date = $slot->start->format('Y-m-d');
            $counts[$date][$slot->start->format('H:i')] = true;
        }

        $days = [];

        for ($day = $start; $day < $end; $day = $day->modify('+1 day')) {
            $date = $day->format('Y-m-d');
            $n = \count($counts[$date] ?? []);
            $days[] = ['date' => $date, 'weekday' => (int) $day->format('N'), 'slots' => $n, 'url' => $n > 0 ? $this->url(array_merge($state->query('day', 'slot', 'week'), ['day' => $date])) : null];
        }

        return [
            'days' => $days,
            'prevUrl' => $start > $currentWeek ? $this->url(array_merge($state->query('week', 'day', 'slot'), ['week' => $start->modify('-7 days')->format('o-\WW')])) : null,
            'nextUrl' => $end->getTimestamp() <= $limit ? $this->url(array_merge($state->query('week', 'day', 'slot'), ['week' => $end->format('o-\WW')])) : null,
        ];
    }

    /**
     * @param list<array<string, mixed>> $resources
     *
     * @return list<Slot>
     */
    private function slots(int $planningId, FlowState $state, array $resources, \DateTimeImmutable $from, \DateTimeImmutable $to, \DateTimeImmutable $now): array
    {
        $ids = null !== $state->resourceId ? [$state->resourceId] : array_map(static fn (array $r): int => (int) $r['id'], $resources);
        $schedules = $this->scheduleLoader->load($planningId, (int) $state->typeId, $ids, new TimeRange($from, $to));

        return $this->calculator->compute(
            $this->plannings->getRules($planningId, $this->timeZone->get()),
            $this->plannings->getTypeRules((int) $state->typeId),
            $schedules,
            $from,
            $to,
            $now,
        );
    }

    private function done(Request $request, int $planningId): PageView|null
    {
        $id = $request->query->get('done');
        $key = (string) $request->query->get('k', '');

        if (!\is_string($id) || !ctype_digit($id) || !hash_equals($this->doneKey((int) $id), $key)) {
            return null;
        }

        $booking = $this->bookings->find((int) $id);

        if (!$booking || (int) $booking['pid'] !== $planningId) {
            return null;
        }

        $start = (new \DateTimeImmutable('@'.$booking['start']))->setTimezone($this->timeZone->get());
        $type = $this->plannings->findType((int) $booking['type']) ?? [];

        return new PageView('done', ['summary' => [
            'type' => (string) ($type['title'] ?? ''),
            'date' => $start->format('Y-m-d'),
            'time' => $start->format('H:i'),
            'status' => (string) $booking['status'],
        ]]);
    }

    private function doneKey(int $id): string
    {
        return substr($this->tokens->forBooking($id, 'done'), 0, 16);
    }

    /**
     * @param list<array<string, mixed>> $resources
     * @param list<array<string, mixed>> $types
     *
     * @return array<string, mixed>
     */
    private function summary(\DateTimeImmutable $start, FlowState $state, array $resources, array $types): array
    {
        return [
            'type' => (string) $this->typeById($types, $state->typeId)['title'],
            'resource' => null === $state->resourceId ? null : (string) ($this->resourceById($resources, $state->resourceId)['name'] ?? ''),
            'date' => $start->format('Y-m-d'),
            'time' => $start->format('H:i'),
        ];
    }

    /**
     * @param list<array<string, mixed>> $types
     * @param list<array<string, mixed>> $resources
     *
     * @return array<string, mixed>
     */
    private function context(array $types, array $resources, FlowState $state): array
    {
        return [
            'type' => $this->typeData($this->typeById($types, $state->typeId)),
            'resource' => null === $state->resourceId ? null : (string) ($this->resourceById($resources, $state->resourceId)['name'] ?? ''),
            'changeUrl' => $this->url($state->query('week', 'day', 'slot')),
        ];
    }

    /**
     * @param array<string, mixed> $type
     *
     * @return array{id: int, title: string, description: string, duration: int}
     */
    private function typeData(array $type): array
    {
        return ['id' => (int) $type['id'], 'title' => (string) $type['title'], 'description' => (string) $type['description'], 'duration' => (int) $type['duration']];
    }

    /**
     * @param list<array<string, mixed>> $types
     *
     * @return array<string, mixed>
     */
    private function typeById(array $types, int|null $id): array
    {
        foreach ($types as $type) {
            if ((int) $type['id'] === $id) {
                return $type;
            }
        }

        throw new \LogicException('Type not in list.');
    }

    /**
     * @param list<array<string, mixed>> $resources
     *
     * @return array<string, mixed>|null
     */
    private function resourceById(array $resources, int $id): array|null
    {
        foreach ($resources as $resource) {
            if ((int) $resource['id'] === $id) {
                return $resource;
            }
        }

        return null;
    }

    /**
     * @param array<string, string> $query
     */
    private function url(array $query): string
    {
        return '?'.http_build_query($query);
    }
}
