<?php

declare(strict_types=1);

namespace Arbeaute\Admin;

use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use Arbeaute\Reservation\Appointment;
use Arbeaute\Reservation\LocalTime;
use DateTimeImmutable;
use PDO;

/** Les personnes attendues un jour donné, pour les prévenir ou annuler d'un geste. */
final class AdminDay
{
    /**
     * Les visites confirmées du jour qui n'ont pas commencé, par heure.
     *
     * @return list<non-empty-list<Appointment>>
     */
    public static function visits(PDO $pdo, string $dateKey, DateTimeImmutable $now): array
    {
        $bounds = LocalTime::localDayBounds($dateKey);
        $visits = [];
        foreach (Sql::rows(
            $pdo,
            "SELECT id FROM appointment WHERE status = 'CONFIRMED' AND startsAt >= ? AND startsAt < ? ORDER BY startsAt, id",
            [LocalTime::toDatabase($bounds['start']), LocalTime::toDatabase($bounds['end'])],
        ) as $row) {
            $appointment = Appointment::find($pdo, Row::string($row, 'id'));
            if ($appointment !== null) {
                // Arzu peut avoir réattribué un soin de la visite à quelqu'un d'autre.
                $visits[($appointment->visitId ?? $appointment->id) . '/' . $appointment->customerId][] = $appointment;
            }
        }

        return array_values(array_filter($visits, static fn (array $visit): bool => $visit[0]->startsAt > $now));
    }

    /**
     * Annule chaque visite dans sa propre transaction : si l'une vient d'être
     * annulée par la personne elle-même, les autres le sont quand même.
     *
     * @param list<non-empty-list<Appointment>> $visits
     * @return list<array{cancelled: non-empty-list<Appointment>, kept: list<Appointment>}>
     */
    public static function cancel(PDO $pdo, array $visits, DateTimeImmutable $now): array
    {
        $results = [];
        foreach ($visits as $visit) {
            try {
                $results[] = AdminAppointments::cancel($pdo, $visit[0]->id, $now, wholeVisit: true);
            } catch (AdminException) {
                continue;
            }
        }

        return $results;
    }
}
