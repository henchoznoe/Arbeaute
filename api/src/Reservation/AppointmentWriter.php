<?php

declare(strict_types=1);

namespace Arbeaute\Reservation;

use Arbeaute\Database\Sql;
use Arbeaute\Reservation\Availability\Slot;
use Arbeaute\Support\Id;
use DateTimeImmutable;
use PDO;

/**
 * Les écritures communes à tous les chemins de réservation. Les bornes
 * d'occupation élargissent le rendez-vous de sa préparation et de son
 * rangement ; elles doivent suivre `startsAt` à chaque écriture, c'est sur
 * elles que porte le contrôle anti-chevauchement.
 */
final class AppointmentWriter
{
    private const int MINUTE = 60;

    /** @return array{startsAt: string, endsAt: string, occupiedStartsAt: string, occupiedEndsAt: string} */
    public static function bounds(DateTimeImmutable $startsAt, int $durationMinutes, int $preparationMinutes, int $cleanupMinutes): array
    {
        $endsAt = $startsAt->modify(sprintf('+%d seconds', $durationMinutes * self::MINUTE));

        return [
            'startsAt' => LocalTime::toDatabase($startsAt),
            'endsAt' => LocalTime::toDatabase($endsAt),
            'occupiedStartsAt' => LocalTime::toDatabase($startsAt->modify(sprintf('-%d seconds', $preparationMinutes * self::MINUTE))),
            'occupiedEndsAt' => LocalTime::toDatabase($endsAt->modify(sprintf('+%d seconds', $cleanupMinutes * self::MINUTE))),
        ];
    }

    /**
     * `source` vaut `PUBLIC` sauf pour un rendez-vous saisi par Arzu ;
     * `allowsOverlap` marque une superposition qu'elle a confirmée.
     *
     * @param array{serviceId: string, customerId: string, serviceName: string, priceCents: int, durationMinutes: int, preparationMinutes: int, cleanupMinutes: int, startsAt: DateTimeImmutable, createdAt: DateTimeImmutable, firstName: ?string, lastName: string, email: string, phone: string, comment: ?string, hasRealdeals?: bool, realdealsValidUntil?: ?string, source?: 'PUBLIC'|'ADMIN', allowsOverlap?: bool, visitId?: ?string, bookingId?: ?string} $data
     */
    public static function insertConfirmed(PDO $pdo, array $data): string
    {
        $id = Id::generate();
        $bounds = self::bounds($data['startsAt'], $data['durationMinutes'], $data['preparationMinutes'], $data['cleanupMinutes']);
        Sql::run(
            $pdo,
            "INSERT INTO appointment (id, serviceId, customerId, serviceNameSnapshot, servicePriceCents, serviceDurationMinutes, preparationMinutes, cleanupMinutes,
                startsAt, endsAt, occupiedStartsAt, occupiedEndsAt, customerFirstName, customerLastName, customerSearchName, customerEmail, customerPhone,
                comment, hasRealdeals, realdealsValidUntil, source, allowsOverlap, visitId, bookingId, createdAt, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'CONFIRMED')",
            [
                $id, $data['serviceId'], $data['customerId'], $data['serviceName'], $data['priceCents'], $data['durationMinutes'],
                $data['preparationMinutes'], $data['cleanupMinutes'],
                $bounds['startsAt'], $bounds['endsAt'], $bounds['occupiedStartsAt'], $bounds['occupiedEndsAt'],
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
