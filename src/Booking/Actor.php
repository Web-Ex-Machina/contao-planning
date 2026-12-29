<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Booking;

enum Actor: string
{
    case Visitor = 'visitor';
    case Staff = 'staff';
    case System = 'system';
}
