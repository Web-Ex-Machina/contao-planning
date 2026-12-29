<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Front;

use Symfony\Component\HttpFoundation\Request;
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
        private readonly SlotBrowser $slotBrowser,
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
            'day' => new PageView('day', ['week' => $this->slotBrowser->week($planningId, (int) $state->typeId, $this->resourceIds($state, $resources), $state->week, $now, $state->query('week', 'day', 'slot'))] + $this->context($types, $resources, $state)),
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
        $start = $this->slotBrowser->parseSlot($state->slot);

        if (!$start || !$this->slotBrowser->isOffered($planningId, (int) $state->typeId, $this->resourceIds($state, $resources), $start, $now)) {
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
        return new PageView('slot', [
            'day' => (string) $state->day,
            'slots' => $this->slotBrowser->day($planningId, (int) $state->typeId, $this->resourceIds($state, $resources), (string) $state->day, $now, $state->query('slot')),
            'error' => $error,
            'backUrl' => $this->url($state->query('day', 'slot')),
        ] + $this->context($types, $resources, $state));
    }

    /**
     * @param list<array<string, mixed>> $resources
     *
     * @return list<int>
     */
    private function resourceIds(FlowState $state, array $resources): array
    {
        return null !== $state->resourceId ? [$state->resourceId] : array_map(static fn (array $r): int => (int) $r['id'], $resources);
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
        return SlotBrowser::url($query);
    }
}
