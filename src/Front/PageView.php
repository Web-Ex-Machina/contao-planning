<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Front;

/**
 * What a front element renders: a step name for the template, its data, or a redirect.
 */
final readonly class PageView
{
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        public string $step,
        public array $data = [],
        public string|null $redirect = null,
        public int $status = 200,
    ) {
    }
}
