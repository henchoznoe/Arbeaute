<?php

declare(strict_types=1);

namespace Arbeaute\Admin;

use Arbeaute\Audit\Audit;
use Arbeaute\Catalog\Publication;
use Arbeaute\Database\Sql;
use Arbeaute\Database\Transaction;
use Arbeaute\Reservation\BookingSettings;
use PDO;

/**
 * Port de `lib/admin/agenda-settings.ts` et `lib/admin/booking-settings.ts` :
 * les jours affichés par l'agenda, et les cinq règles de réservation.
 */
final class AdminSettings
{
    /** Lundi d'abord, dimanche en dernier : l'ordre dans lequel l'agenda se lit. */
    public const array DAY_ORDER = [1, 2, 3, 4, 5, 6, 0];
    public const array SLOT_INTERVAL_OPTIONS = [5, 10, 15, 20, 30, 60];
    private const array DAY_LABELS = [1 => 'Lundi', 2 => 'Mardi', 3 => 'Mercredi', 4 => 'Jeudi', 5 => 'Vendredi', 6 => 'Samedi', 0 => 'Dimanche'];

    /** @return list<int> */
    public static function visibleDays(PDO $pdo): array
    {
        $rows = Sql::rows($pdo, "SELECT visibleDays FROM agenda_settings WHERE id = 'default'");
        $raw = $rows[0]['visibleDays'] ?? null;
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        $days = self::sorted(is_array($decoded) ? $decoded : []);

        return $days === [] ? self::DAY_ORDER : $days;
    }

    /**
     * Garde au moins un jour : un agenda sans colonne ne servirait à rien.
     *
     * @param list<mixed> $days
     */
    public static function saveVisibleDays(PDO $pdo, array $days): void
    {
        $visible = self::sorted($days);
        if ($visible === [] || count($visible) !== count(array_unique(array_map(static fn (mixed $day): string => is_scalar($day) ? (string) $day : '', $days)))) {
            throw new AdminException('invalid');
        }
        Transaction::run($pdo, static function (PDO $pdo) use ($visible): void {
            $previous = Sql::rows($pdo, "SELECT visibleDays FROM agenda_settings WHERE id = 'default' FOR UPDATE")[0] ?? null;
            $json = json_encode($visible, JSON_THROW_ON_ERROR);
            Sql::run($pdo, "INSERT INTO agenda_settings (id, visibleDays) VALUES ('default', ?) ON DUPLICATE KEY UPDATE visibleDays = VALUES(visibleDays)", [$json]);
            $previousDays = $previous === null ? null : self::visibleDaysFrom($previous['visibleDays'] ?? null);
            Audit::write(
                $pdo,
                'ADMIN',
                'admin',
                'AGENDA_SETTINGS',
                'default',
                $previous === null ? 'CREATED' : 'UPDATED',
                'Jours affichés dans l’agenda',
                $previousDays === null ? null : ['visibleDays' => self::describe($previousDays)],
                ['visibleDays' => self::describe($visible)],
            );
        });
    }

    /**
     * Le délai doit rester plus court que la période réservable, comptée en
     * mois de 28 jours pour rester vrai en février.
     */
    public static function saveBookingSettings(PDO $pdo, BookingSettings $settings): void
    {
        if ($settings->minBookingNoticeHours < 0 || $settings->minBookingNoticeHours > 720
            || $settings->bookingHorizonMonths < 1 || $settings->bookingHorizonMonths > 12
            || !in_array($settings->slotIntervalMinutes, self::SLOT_INTERVAL_OPTIONS, true)
            || $settings->lateRequestFloorHours < 0 || $settings->lateRequestFloorHours > 240
            || $settings->minBookingNoticeHours >= $settings->bookingHorizonMonths * 28 * 24) {
            throw new AdminException('invalid');
        }
        Transaction::run($pdo, static function (PDO $pdo) use ($settings): void {
            $exists = Sql::int($pdo, "SELECT COUNT(*) FROM booking_settings WHERE id = 'default' FOR UPDATE") > 0;
            $previous = BookingSettings::load($pdo);
            Sql::run(
                $pdo,
                "INSERT INTO booking_settings (id, minBookingNoticeHours, bookingHorizonMonths, slotIntervalMinutes, lateRequestsEnabled, lateRequestFloorHours)
                 VALUES ('default', ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE minBookingNoticeHours = VALUES(minBookingNoticeHours), bookingHorizonMonths = VALUES(bookingHorizonMonths),
                   slotIntervalMinutes = VALUES(slotIntervalMinutes), lateRequestsEnabled = VALUES(lateRequestsEnabled), lateRequestFloorHours = VALUES(lateRequestFloorHours)",
                [$settings->minBookingNoticeHours, $settings->bookingHorizonMonths, $settings->slotIntervalMinutes, $settings->lateRequestsEnabled ? 1 : 0, $settings->lateRequestFloorHours],
            );
            Audit::write(
                $pdo,
                'ADMIN',
                'admin',
                'BOOKING_SETTINGS',
                'default',
                $exists ? 'UPDATED' : 'CREATED',
                'Règles de réservation',
                $exists ? self::bookingValues($previous) : null,
                self::bookingValues($settings),
            );
            // Le délai et la période réservable sont cités par les pages publiques.
            Publication::request($pdo);
        });
    }

    /** @return array<string, int|bool> */
    public static function bookingValues(BookingSettings $settings): array
    {
        return [
            'minBookingNoticeHours' => $settings->minBookingNoticeHours,
            'bookingHorizonMonths' => $settings->bookingHorizonMonths,
            'slotIntervalMinutes' => $settings->slotIntervalMinutes,
            'lateRequestsEnabled' => $settings->lateRequestsEnabled,
            'lateRequestFloorHours' => $settings->lateRequestFloorHours,
        ];
    }

    /** @return list<int> */
    private static function visibleDaysFrom(mixed $raw): array
    {
        $decoded = is_string($raw) ? json_decode($raw, true) : null;

        return self::sorted(is_array($decoded) ? $decoded : []);
    }

    /**
     * @param array<mixed> $days
     * @return list<int>
     */
    private static function sorted(array $days): array
    {
        $numbers = array_map(static fn (mixed $day): ?int => is_int($day) ? $day : (is_string($day) && preg_match('/^[0-6]$/', $day) === 1 ? (int) $day : null), $days);

        return array_values(array_filter(self::DAY_ORDER, static fn (int $day): bool => in_array($day, $numbers, true)));
    }

    /** @param list<int> $days */
    private static function describe(array $days): string
    {
        return count($days) === count(self::DAY_ORDER)
            ? 'Tous les jours affichés'
            : implode(', ', array_map(static fn (int $day): string => self::DAY_LABELS[$day], $days)) . ' affichés';
    }
}
