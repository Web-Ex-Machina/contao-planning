<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Booking;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Personal link token: HMAC of booking id and a per-booking nonce. Only the nonce
 * and sha256(token) are stored; clearing the nonce kills the link.
 */
class BookingToken
{
    public function __construct(
        #[Autowire('%kernel.secret%')]
        private readonly string $secret,
    ) {
    }

    public function newNonce(): string
    {
        return bin2hex(random_bytes(16));
    }

    public function forBooking(int $id, string $nonce): string
    {
        return rtrim(strtr(base64_encode(hash_hmac('sha256', $id.':'.$nonce, $this->secret, true)), '+/', '-_'), '=');
    }

    public function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
