<?php

declare(strict_types=1);

namespace Arbeaute\Reservation;

use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use PDO;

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

    /**
     * Lu à chaque requête : la version Next.js mettait ces réglages en cache,
     * mais une lecture d'une ligne par clé primaire ne coûte rien ici.
     */
    public static function load(PDO $pdo): self
    {
        $row = Sql::rows($pdo, "SELECT minBookingNoticeHours, bookingHorizonMonths, slotIntervalMinutes, lateRequestsEnabled, lateRequestFloorHours FROM booking_settings WHERE id = 'default'")[0] ?? null;

        return $row === null ? self::defaults() : new self(
            Row::int($row, 'minBookingNoticeHours'),
            Row::int($row, 'bookingHorizonMonths'),
            Row::int($row, 'slotIntervalMinutes'),
            Row::bool($row, 'lateRequestsEnabled'),
            Row::int($row, 'lateRequestFloorHours'),
        );
    }

    /** Variante sans les demandes de dernière minute, pour les séances de forfait. */
    public function withoutLateRequests(): self
    {
        return new self($this->minBookingNoticeHours, $this->bookingHorizonMonths, $this->slotIntervalMinutes, false, $this->lateRequestFloorHours);
    }

    /** « 12 heures », « 2 jours » : le préavis, lisible dans une phrase. */
    public static function formatNotice(int $hours): string
    {
        if ($hours < 24) {
            return $hours . ' heure' . ($hours > 1 ? 's' : '');
        }
        $days = (int) round($hours / 24);

        return $days . ' jour' . ($days > 1 ? 's' : '');
    }

    /** « 3 mois » : jusqu'où va le calendrier. */
    public static function formatHorizon(int $months): string
    {
        return $months . ' mois';
    }
}
