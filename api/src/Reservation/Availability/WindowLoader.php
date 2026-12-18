<?php

declare(strict_types=1);

namespace Arbeaute\Reservation\Availability;

interface WindowLoader
{
    /** `null` quand le soin n'est pas réservable dans ce contexte. */
    public function load(WindowRequest $request): ?AvailabilityWindow;
}
