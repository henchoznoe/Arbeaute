<?php

declare(strict_types=1);

namespace Arbeaute\Reservation;

/** Port de `BookingSettingsValues` : les cinq réglages de la ligne `booking_settings`. */
final readonly class BookingSettings
{
    public function __construct(
        public int $minBookingNoticeHours = 12,
        public int $bookingHorizonMonths = 3,
        public int $slotIntervalMinutes = 15,
        public bool $lateRequestsEnabled = false,
        public int $lateRequestFloorHours = 2,
    ) {
    }

    public static function defaults(): self
    {
        return new self();
    }
}
