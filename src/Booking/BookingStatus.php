<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Booking;

enum BookingStatus: string
{
    case AwaitingPayment = 'awaiting_payment';
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Refused = 'refused';
    case Cancelled = 'cancelled';
    case Expired = 'expired';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $s): string => $s->value, self::cases());
    }

    /**
     * Pending → pending and confirmed → confirmed|pending are moves.
     */
    public function canTransitionTo(self $to): bool
    {
        return \in_array($to, match ($this) {
            self::AwaitingPayment => [self::Pending, self::Confirmed, self::Expired],
            self::Pending => [self::Pending, self::Confirmed, self::Refused, self::Cancelled, self::Expired],
            self::Confirmed => [self::Pending, self::Confirmed, self::Cancelled],
            self::Refused, self::Cancelled, self::Expired => [],
        }, true);
    }

    public function isOpen(): bool
    {
        return self::Pending === $this || self::Confirmed === $this;
    }
}
