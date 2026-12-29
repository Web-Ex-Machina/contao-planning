<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Tests\Booking;

use PHPUnit\Framework\TestCase;
use WEM\PlanningBundle\Booking\BookingToken;

class BookingTokenTest extends TestCase
{
    public function testTokenIsDeterministicUrlSafeAndBoundToNonce(): void
    {
        $tokens = new BookingToken('secret');
        $nonce = $tokens->newNonce();
        $token = $tokens->forBooking(42, $nonce);

        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $token);
        $this->assertSame($token, $tokens->forBooking(42, $nonce));
        $this->assertNotSame($token, $tokens->forBooking(43, $nonce));
        $this->assertNotSame($token, $tokens->forBooking(42, $tokens->newNonce()));
        $this->assertNotSame($token, (new BookingToken('other'))->forBooking(42, $nonce));
    }

    public function testNonceAndHash(): void
    {
        $tokens = new BookingToken('secret');

        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $tokens->newNonce());
        $this->assertNotSame($tokens->newNonce(), $tokens->newNonce());
        $this->assertSame(hash('sha256', 'abc'), $tokens->hash('abc'));
    }
}
