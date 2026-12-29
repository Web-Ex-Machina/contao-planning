<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Booking;

final readonly class BookingRequest
{
    /**
     * @param int|null $resourceId null = anyone free
     */
    public function __construct(
        public int $planningId,
        public int $typeId,
        public int|null $resourceId,
        public \DateTimeImmutable $start,
        public string $firstname,
        public string $lastname,
        public string $email,
        public string $phone,
        public string $message,
    ) {
    }
}
