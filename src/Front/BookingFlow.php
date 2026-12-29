<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Front;

/**
 * Turns the booking page query string into the current step. Unknown values send
 * the visitor back to the step that asks for them.
 */
class BookingFlow
{
    /**
     * @param array<string, mixed>       $query
     * @param list<array<string, mixed>> $types     published types of the planning
     * @param list<array<string, mixed>> $resources resources allowed for the chosen type
     */
    public function resolve(array $query, array $types, array $resources, int|null $fixedType): FlowState
    {
        $typeIds = array_map(static fn (array $t): int => (int) $t['id'], $types);
        $typeFixed = null !== $fixedType && \in_array($fixedType, $typeIds, true);

        $typeId = match (true) {
            $typeFixed => $fixedType,
            1 === \count($typeIds) => $typeIds[0],
            default => $this->pickId($query['type'] ?? null, $typeIds),
        };

        if (null === $typeId) {
            return new FlowState('type');
        }

        $typeFixed = $typeFixed || 1 === \count($typeIds);
        $resourceIds = array_map(static fn (array $r): int => (int) $r['id'], $resources);
        $any = false;
        $resourceFixed = 1 === \count($resourceIds);

        if ($resourceFixed) {
            $resourceId = $resourceIds[0];
        } elseif ([] !== $resourceIds && 'any' === ($query['resource'] ?? null)) {
            $resourceId = null;
            $any = true;
        } else {
            $resourceId = $this->pickId($query['resource'] ?? null, $resourceIds);
        }

        if (null === $resourceId && !$any) {
            return new FlowState('resource', $typeId, $typeFixed);
        }

        $week = $this->validWeek($query['week'] ?? null);
        $day = $this->validDay($query['day'] ?? null);

        if (null === $day) {
            return new FlowState('day', $typeId, $typeFixed, $resourceId, $any, $resourceFixed, $week);
        }

        $slot = \is_string($query['slot'] ?? null) && 1 === preg_match('/^'.preg_quote($day, '/').'T([01]\d|2[0-3]):[0-5]\d$/', $query['slot']) ? $query['slot'] : null;

        return new FlowState(null === $slot ? 'slot' : 'form', $typeId, $typeFixed, $resourceId, $any, $resourceFixed, $week, $day, $slot);
    }

    /**
     * @param list<int> $allowed
     */
    private function pickId(mixed $value, array $allowed): int|null
    {
        return \is_string($value) && ctype_digit($value) && \in_array((int) $value, $allowed, true) ? (int) $value : null;
    }

    private function validWeek(mixed $value): string|null
    {
        if (!\is_string($value) || !preg_match('/^(\d{4})-W(\d{2})$/', $value, $m)) {
            return null;
        }

        $date = (new \DateTimeImmutable())->setISODate((int) $m[1], (int) $m[2]);

        return $date->format('o-\WW') === $value ? $value : null;
    }

    private function validDay(mixed $value): string|null
    {
        if (!\is_string($value)) {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date && $date->format('Y-m-d') === $value ? $value : null;
    }
}
