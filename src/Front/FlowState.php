<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Front;

final readonly class FlowState
{
    /**
     * @param 'type'|'resource'|'day'|'slot'|'form' $step
     */
    public function __construct(
        public string $step,
        public int|null $typeId = null,
        public bool $typeFixed = false,
        public int|null $resourceId = null,
        public bool $anyResource = false,
        public bool $resourceFixed = false,
        public string|null $week = null,
        public string|null $day = null,
        public string|null $slot = null,
    ) {
    }

    /**
     * Query parameters that lead back to this state, minus the given keys.
     *
     * @return array<string, string>
     */
    public function query(string ...$without): array
    {
        $query = array_filter(
            [
                'type' => $this->typeFixed || null === $this->typeId ? null : (string) $this->typeId,
                'resource' => $this->anyResource ? 'any' : ($this->resourceFixed || null === $this->resourceId ? null : (string) $this->resourceId),
                'week' => $this->week,
                'day' => $this->day,
                'slot' => $this->slot,
            ],
            static fn (string|null $v): bool => null !== $v,
        );

        return array_diff_key($query, array_flip($without));
    }
}
