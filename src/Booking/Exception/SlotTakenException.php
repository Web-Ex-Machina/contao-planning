<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Booking\Exception;

/**
 * The slot is not (or no longer) offered.
 */
class SlotTakenException extends \RuntimeException
{
}
