<?php

declare(strict_types=1);

namespace Arbeaute\Reservation;

use Arbeaute\Database\Sql;
use Arbeaute\Reservation\Availability\Slot;
use Arbeaute\Support\Id;
use DateTimeImmutable;
use PDO;

/** Les écritures communes à tous les chemins de réservation. */
final class AppointmentWriter
{
    /** @return array{startsAt: string, endsAt: string} */
    public static function bounds(DateTimeImmutable $startsAt, int $durationMinutes): array
    {
        return [
            'startsAt' => LocalTime::toDatabase($startsAt),
            'endsAt' => LocalTime::toDatabase($startsAt->modify("+{$durationMinutes} minutes")),
        ];
    }

    /**
     * `source` vaut `PUBLIC` sauf pour un rendez-vous saisi par Arzu ;
     * `allowsOverlap` marque une superposition qu'elle a confirmée.
     *
     * @param array{serviceId: string, customerId: string, serviceName: string, priceCents: int, durationMinutes: int, startsAt: DateTimeImmutable, createdAt: DateTimeImmutable, firstName: ?string, lastName: string, email: string, phone: string, comment: ?string, hasRealdeals?: bool, realdealsValidUntil?: ?string, source?: 'PUBLIC'|'ADMIN', allowsOverlap?: bool, visitId?: ?string, bookingId?: ?string} $data
     */
    public static function insertConfirmed(PDO $pdo, array $data): string
    {
        $id = Id::generate();
        $bounds = self::bounds($data['startsAt'], $data['durationMinutes']);
        Sql::run(
            $pdo,
            "INSERT INTO appointment (id, serviceId, customerId, serviceNameSnapshot, servicePriceCents, serviceDurationMinutes,
                startsAt, endsAt, customerFirstName, customerLastName, customerSearchName, customerEmail, customerPhone,
                comment, hasRealdeals, realdealsValidUntil, source, allowsOverlap, visitId, bookingId, createdAt, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'CONFIRMED')",
            [
                $id, $data['serviceId'], $data['customerId'], $data['serviceName'], $data['priceCents'], $data['durationMinutes'],
                $bounds['startsAt'], $bounds['endsAt'],
                $data['firstName'], $data['lastName'], Customers::searchName($data['firstName'], $data['lastName']),
                $data['email'], $data['phone'], $data['comment'],
                ($data['hasRealdeals'] ?? false) ? 1 : 0, $data['realdealsValidUntil'] ?? null,
                $data['source'] ?? 'PUBLIC', ($data['allowsOverlap'] ?? false) ? 1 : 0,
                $data['visitId'] ?? null, $data['bookingId'] ?? null, LocalTime::toDatabase($data['createdAt']),
            ],
        );

        return $id;
    }

    /** L'activité alimente le fil « Nouveautés » d'Arzu. */
    public static function recordActivity(PDO $pdo, string $type, Appointment $appointment, ?DateTimeImmutable $previousStartsAt = null): string
    {
        $id = Id::generate();
        Sql::run(
            $pdo,
            'INSERT INTO appointment_activity (id, type, appointmentId, customerFirstNameSnapshot, customerLastNameSnapshot, serviceNameSnapshot, appointmentStartsAt, previousAppointmentStartsAt)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $id, $type, $appointment->id, $appointment->customerFirstName, $appointment->customerLastName, $appointment->serviceName,
                LocalTime::toDatabase($appointment->startsAt), $previousStartsAt === null ? null : LocalTime::toDatabase($previousStartsAt),
            ],
        );

        return $id;
    }

    /**
     * L'heure demandée figure-t-elle parmi les créneaux, avec la bonne nature ?
     * Depuis les demandes de dernière minute, la liste contient aussi les heures
     * trop proches pour être réservées en ligne : la nature est décisive.
     *
     * @param list<Slot> $slots
     */
    public static function offers(array $slots, DateTimeImmutable $startsAt, bool $onRequest = false): bool
    {
        $iso = LocalTime::toIso($startsAt);
        foreach ($slots as $slot) {
            if ($slot->startsAt === $iso && $slot->onRequest === $onRequest) {
                return true;
            }
        }

        return false;
    }
}
