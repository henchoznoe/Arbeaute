<?php

declare(strict_types=1);

namespace Arbeaute\Reservation\Availability;

enum DayState: string
{
    case Available = 'AVAILABLE';
    case OnRequest = 'ON_REQUEST';
    case Full = 'FULL';
    case Closed = 'CLOSED';
}
