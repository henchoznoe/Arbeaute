<?php

declare(strict_types=1);

namespace Arbeaute\Reservation;

use Arbeaute\Audit\Audit;
use Arbeaute\Database\BookingLock;
use Arbeaute\Database\DatabaseSignal;
use Arbeaute\Database\Sql;
use Arbeaute\Database\Transaction;
use Arbeaute\Packages\Milestones;
use Arbeaute\Reservation\Availability\Availability;
use Arbeaute\Reservation\Availability\PdoWindowLoader;
use Arbeaute\Reservation\Availability\WindowRequest;
use DateTimeImmutable;
use PDO;
use PDOException;

/**
 * Port de `lib/reservation/appointments.ts` : réserver, déplacer et annuler
 * depuis le site public. Chaque écriture prend le verrou de réservation,
 * revérifie le créneau sur l'état le plus récent, puis écrit ; le trigger
 * anti-chevauchement reste le dernier garde-fou.
 */
final readonly class Appointments
{
    public function __construct(private PDO $pdo)
    {
    }

    /**
     * @param array{serviceId: string, startsAt: DateTimeImmutable, hasRealdeals?: bool, firstName: ?string, lastName: string, email: string, phone: string, comment: ?string} $input
     * @return array{appointment: Appointment, customer: Customer}
     */
    public function create(array $input, DateTimeImmutable $now): array
    {
        $settings = BookingSettings::load($this->pdo);
        $withRealdeals = $input['hasRealdeals'] ?? false;

        return $this->guard(fn (): array => Transaction::run($this->pdo, function (PDO $pdo) use ($input, $now, $settings, $withRealdeals): array {
            BookingLock::acquire($pdo);
            $service = BookableService::find($pdo, $input['serviceId'], $withRealdeals)
                ?? throw new ReservationException($withRealdeals ? 'REALDEALS_UNAVAILABLE' : 'SLOT_UNAVAILABLE');
            $dateKey = LocalTime::localDateKey($input['startsAt']);
            if ($withRealdeals && !Realdeals::acceptsOn($service->realdealsValidUntil, $dateKey)) {
                throw new ReservationException('REALDEALS_UNAVAILABLE');
            }

            $slots = (new Availability(new PdoWindowLoader($pdo)))->slotsForDay(new WindowRequest($service->id, $dateKey, $dateKey, timings: $service->timings()), $now, $settings);
            if (!AppointmentWriter::offers($slots, $input['startsAt'])) {
                throw new ReservationException('SLOT_UNAVAILABLE');
            }

            $customer = Customers::upsert($pdo, $input['firstName'], $input['lastName'], $input['email'], $input['phone']);
            $id = AppointmentWriter::insertConfirmed($pdo, [
                'serviceId' => $service->id,
                'customerId' => $customer->id,
                'serviceName' => $service->name,
                'priceCents' => $service->priceCents,
                'durationMinutes' => $service->durationMinutes,
                'preparationMinutes' => $service->preparationMinutes,
                'cleanupMinutes' => $service->cleanupMinutes,
                'startsAt' => $input['startsAt'],
                'firstName' => $input['firstName'],
                'lastName' => $input['lastName'],
                'email' => $input['email'],
                'phone' => $input['phone'],
                'comment' => $input['comment'],
                'hasRealdeals' => $withRealdeals,
                'realdealsValidUntil' => $withRealdeals ? $service->realdealsValidUntil : null,
            ]);
            $appointment = Appointment::find($pdo, $id) ?? throw new \LogicException('Rendez-vous introuvable après écriture.');
            $activityId = AppointmentWriter::recordActivity($pdo, 'CREATED', $appointment);
            Audit::write($pdo, 'CUSTOMER', $customer->id, 'APPOINTMENT', $id, 'CREATED', $appointment->serviceName, after: [
                'serviceId' => $appointment->serviceId,
                ...self::auditValues($appointment),
                'activityId' => $activityId,
                'status' => $appointment->status,
            ]);

            return ['appointment' => $appointment, 'customer' => $customer];
        }));
    }

    /**
     * Un déplacement reste strictement dans les heures réservables : un
     * rendez-vous acquis ne bascule jamais vers une simple demande.
     */
    public function move(string $appointmentId, string $customerId, DateTimeImmutable $startsAt, DateTimeImmutable $now): Appointment
    {
        $settings = BookingSettings::load($this->pdo);

        return $this->guard(fn (): Appointment => Transaction::run($this->pdo, function (PDO $pdo) use ($appointmentId, $customerId, $startsAt, $now, $settings): Appointment {
            BookingLock::acquire($pdo);
            $current = $this->ownedConfirmed($pdo, $appointmentId, $customerId, $now);

            $dateKey = LocalTime::localDateKey($startsAt);
            // Un rendez-vous pris avec un bon garde ses durées et l'échéance de son bon.
            $request = $current->hasRealdeals
                ? new WindowRequest($current->serviceId, $dateKey, $dateKey, [$current->id], $current->timingsFromSnapshot(), validUntil: $current->realdealsValidUntil)
                : new WindowRequest($current->serviceId, $dateKey, $dateKey, [$current->id]);
            $slots = (new Availability(new PdoWindowLoader($pdo)))->slotsForDay($request, $now, $settings);
            if (!AppointmentWriter::offers($slots, $startsAt)) {
                throw new ReservationException('SLOT_UNAVAILABLE');
            }

            $bounds = AppointmentWriter::bounds($startsAt, $current->durationMinutes, $current->preparationMinutes, $current->cleanupMinutes);
            Sql::run($pdo, 'UPDATE appointment SET startsAt = ?, endsAt = ?, occupiedStartsAt = ?, occupiedEndsAt = ? WHERE id = ?', [...array_values($bounds), $current->id]);
            Milestones::syncForAppointment($pdo, $current->id);

            $moved = (Appointment::find($pdo, $current->id) ?? throw new \LogicException('Rendez-vous introuvable.'))->withPreviousStartsAt($current->startsAt);
            $activityId = AppointmentWriter::recordActivity($pdo, 'RESCHEDULED', $moved, $current->startsAt);
            Audit::write($pdo, 'CUSTOMER', $customerId, 'APPOINTMENT', $moved->id, 'RESCHEDULED', $moved->serviceName,
                before: self::auditValues($current),
                after: [...self::auditValues($moved), 'activityId' => $activityId],
            );

            return $moved;
        }));
    }

    /** Une séance de forfait annulée attend la décision d'Arzu : rendue ou décomptée. */
    public function cancel(string $appointmentId, string $customerId, DateTimeImmutable $now): Appointment
    {
        return $this->guard(fn (): Appointment => Transaction::run($this->pdo, function (PDO $pdo) use ($appointmentId, $customerId, $now): Appointment {
            $current = $this->ownedConfirmed($pdo, $appointmentId, $customerId, $now);

            Sql::run($pdo, "UPDATE appointment SET status = 'CANCELLED', cancelledAt = ? WHERE id = ?", [LocalTime::toDatabase($now), $current->id]);
            Sql::run($pdo, "UPDATE package_session SET creditState = 'DECISION_REQUIRED' WHERE appointmentId = ?", [$current->id]);
            Milestones::syncForAppointment($pdo, $current->id);

            $cancelled = Appointment::find($pdo, $current->id) ?? throw new \LogicException('Rendez-vous introuvable.');
            $activityId = AppointmentWriter::recordActivity($pdo, 'CANCELLED', $cancelled);
            Audit::write($pdo, 'CUSTOMER', $customerId, 'APPOINTMENT', $cancelled->id, 'CANCELLED', $cancelled->serviceName,
                before: [...self::auditValues($current), 'status' => $current->status],
                after: [...self::auditValues($cancelled), 'activityId' => $activityId, 'status' => $cancelled->status],
            );

            return $cancelled;
        }));
    }

    private function ownedConfirmed(PDO $pdo, string $appointmentId, string $customerId, DateTimeImmutable $now): Appointment
    {
        $appointment = Appointment::find($pdo, $appointmentId, forUpdate: true);
        if ($appointment === null || $appointment->customerId !== $customerId || $appointment->status !== 'CONFIRMED'
            || !LocalTime::canCustomerChangeAppointment($appointment->startsAt, $now)) {
            throw new ReservationException('APPOINTMENT_UNAVAILABLE');
        }

        return $appointment;
    }

    /** @return array<string, scalar> */
    private static function auditValues(Appointment $appointment): array
    {
        return Audit::appointmentValues($appointment->startsAt, $appointment->endsAt, $appointment->serviceName, $appointment->durationMinutes, $appointment->priceCents, $appointment->hasRealdeals);
    }

    /**
     * Un chevauchement refusé par la base, au dernier moment, se lit comme un
     * créneau qui vient d'être pris.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    private function guard(callable $work): mixed
    {
        try {
            return $work();
        } catch (PDOException $exception) {
            if (DatabaseSignal::is($exception, 'appointment_overlap')) {
                throw new ReservationException('SLOT_UNAVAILABLE');
            }
            throw $exception;
        }
    }
}
