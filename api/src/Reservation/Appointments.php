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
use Arbeaute\Reservation\Availability\ServiceTimings;
use Arbeaute\Reservation\Availability\WindowRequest;
use Arbeaute\Support\Id;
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
        $visit = ['startsAt' => $input['startsAt'], 'services' => [['serviceId' => $input['serviceId'], 'hasRealdeals' => $input['hasRealdeals'] ?? false]]];
        $booked = $this->book(['visits' => [$visit]] + $input, $now);

        return ['appointment' => $booked['visits'][0][0], 'customer' => $booked['customer']];
    }

    /**
     * Toutes les dates, ou aucune.
     *
     * @param array{visits: non-empty-list<array{startsAt: DateTimeImmutable, services: non-empty-list<array{serviceId: string, hasRealdeals: bool}>}>, firstName: ?string, lastName: string, email: string, phone: string, comment: ?string} $input
     * @return array{visits: non-empty-list<non-empty-list<Appointment>>, customer: Customer} visites triées par heure
     */
    public function book(array $input, DateTimeImmutable $now): array
    {
        $settings = BookingSettings::load($this->pdo);

        return $this->guard(fn (): array => Transaction::run($this->pdo, function (PDO $pdo) use ($input, $now, $settings): array {
            BookingLock::acquire($pdo);
            $customer = Customers::upsert($pdo, $input['firstName'], $input['lastName'], $input['email'], $input['phone']);
            $contact = [
                'customerId' => $customer->id,
                'firstName' => $input['firstName'],
                'lastName' => $input['lastName'],
                'email' => $input['email'],
                'phone' => $input['phone'],
                'comment' => $input['comment'],
                'bookingId' => count($input['visits']) > 1 ? Id::generate() : null,
            ];

            // Chaque date s'écrit avant le calcul de la suivante, qui la voit donc occupée.
            $visits = [];
            foreach ($input['visits'] as $index => $visit) {
                $visits[] = $this->bookVisit($pdo, $index, $visit, $contact, $now, $settings);
            }
            usort($visits, static fn (array $a, array $b): int => $a[0]->startsAt <=> $b[0]->startsAt);

            return ['visits' => $visits, 'customer' => $customer];
        }));
    }

    /**
     * @param array{startsAt: DateTimeImmutable, services: non-empty-list<array{serviceId: string, hasRealdeals: bool}>} $visit
     * @param array{customerId: string, firstName: ?string, lastName: string, email: string, phone: string, comment: ?string, bookingId: ?string} $contact
     * @return non-empty-list<Appointment>
     */
    private function bookVisit(PDO $pdo, int $index, array $visit, array $contact, DateTimeImmutable $now, BookingSettings $settings): array
    {
        $dateKey = LocalTime::localDateKey($visit['startsAt']);
        $services = [];
        foreach ($visit['services'] as $choice) {
            // Un par un, pour ne mettre en cause le bon que si c'est lui qui manque.
            $service = Visit::services($pdo, [$choice])[0]
                ?? throw new ReservationException($choice['hasRealdeals'] ? 'REALDEALS_UNAVAILABLE' : 'SLOT_UNAVAILABLE', $index);
            if ($choice['hasRealdeals'] && !Realdeals::acceptsOn($service->realdealsValidUntil, $dateKey)) {
                throw new ReservationException('REALDEALS_UNAVAILABLE', $index);
            }
            $services[] = $service;
        }

        $timings = array_map(static fn (BookableService $service): ServiceTimings => $service->timings(), $services);
        $slots = (new Availability(new PdoWindowLoader($pdo)))->slotsForDay(new WindowRequest($services[0]->id, $dateKey, $dateKey, timings: Visit::timings($timings)), $now, $settings);
        if (!AppointmentWriter::offers($slots, $visit['startsAt'])) {
            throw new ReservationException('SLOT_UNAVAILABLE', $index);
        }

        $visitId = count($services) > 1 ? Id::generate() : null;
        $offsets = Visit::offsets($timings);
        $appointments = [];
        foreach ($services as $position => $service) {
            $withRealdeals = $visit['services'][$position]['hasRealdeals'];
            $id = $this->guard(fn (): string => AppointmentWriter::insertConfirmed($pdo, $contact + [
                'serviceId' => $service->id,
                'serviceName' => $service->name,
                'priceCents' => $service->priceCents,
                'durationMinutes' => $service->durationMinutes,
                'preparationMinutes' => $service->preparationMinutes,
                'cleanupMinutes' => $service->cleanupMinutes,
                'createdAt' => $now,
                'startsAt' => $visit['startsAt']->modify("+{$offsets[$position]} minutes"),
                'hasRealdeals' => $withRealdeals,
                'realdealsValidUntil' => $withRealdeals ? $service->realdealsValidUntil : null,
                'visitId' => $visitId,
            ]), $index);
            $appointment = Appointment::find($pdo, $id) ?? throw new \LogicException('Rendez-vous introuvable après écriture.');
            $activityId = AppointmentWriter::recordActivity($pdo, 'CREATED', $appointment);
            Audit::write($pdo, 'CUSTOMER', $contact['customerId'], 'APPOINTMENT', $id, 'CREATED', $appointment->serviceName, after: [
                'serviceId' => $appointment->serviceId,
                ...self::auditValues($appointment),
                'activityId' => $activityId,
                'status' => $appointment->status,
            ]);
            $appointments[] = $appointment;
        }

        return $appointments;
    }

    /**
     * Toute la visite se déplace, quel que soit le soin désigné : `startsAt` est
     * l'heure d'arrivée. Un déplacement reste strictement dans les heures
     * réservables : un rendez-vous acquis ne bascule jamais vers une simple demande.
     *
     * @return non-empty-list<Appointment> avec `previousStartsAt`
     */
    public function move(string $appointmentId, string $customerId, DateTimeImmutable $startsAt, DateTimeImmutable $now): array
    {
        $settings = BookingSettings::load($this->pdo);

        return $this->guard(fn (): array => Transaction::run($this->pdo, function (PDO $pdo) use ($appointmentId, $customerId, $startsAt, $now, $settings): array {
            BookingLock::acquire($pdo);
            $members = self::changeable($pdo, $appointmentId, $customerId, $now, forUpdate: true);
            if ($members === []) {
                throw new ReservationException('APPOINTMENT_UNAVAILABLE');
            }

            $dateKey = LocalTime::localDateKey($startsAt);
            $request = Visit::moveRequest($pdo, $members, $dateKey, $dateKey);
            if ($request === null || !AppointmentWriter::offers((new Availability(new PdoWindowLoader($pdo)))->slotsForDay($request, $now, $settings), $startsAt)) {
                throw new ReservationException('SLOT_UNAVAILABLE');
            }

            $visit = VisitMover::apply($pdo, $members, $startsAt);
            $groupedWith = null;
            foreach ($visit as $index => $moved) {
                $activityId = AppointmentWriter::recordActivity($pdo, 'RESCHEDULED', $moved, $moved->previousStartsAt);
                $auditId = Audit::write($pdo, 'CUSTOMER', $customerId, 'APPOINTMENT', $moved->id, 'RESCHEDULED', $moved->serviceName,
                    before: self::auditValues($members[$index]),
                    after: [...self::auditValues($moved), 'activityId' => $activityId, ...Audit::group($groupedWith)],
                );
                $groupedWith ??= $auditId;
            }

            return $visit;
        }));
    }

    /**
     * Le soin désigné, ou toute sa visite ; les autres gardent leur heure. Une
     * séance de forfait annulée attend la décision d'Arzu : rendue ou décomptée.
     *
     * @return array{cancelled: non-empty-list<Appointment>, kept: list<Appointment>}
     */
    public function cancel(string $appointmentId, string $customerId, DateTimeImmutable $now, bool $wholeVisit = false): array
    {
        return $this->guard(fn (): array => Transaction::run($this->pdo, function (PDO $pdo) use ($appointmentId, $customerId, $now, $wholeVisit): array {
            // Deux soins d'une visite annulés en même temps se suivent au lieu de se croiser.
            BookingLock::acquire($pdo);
            $cancelled = [];
            $kept = [];
            $groupedWith = null;
            foreach (self::changeable($pdo, $appointmentId, $customerId, $now, forUpdate: true) as $member) {
                if ($wholeVisit || $member->id === $appointmentId) {
                    [$cancelled[], $auditId] = $this->cancelOne($pdo, $member, $customerId, $now, $groupedWith);
                    $groupedWith ??= $auditId;
                } else {
                    $kept[] = $member;
                }
            }
            if ($cancelled === []) {
                throw new ReservationException('APPOINTMENT_UNAVAILABLE');
            }

            return ['cancelled' => $cancelled, 'kept' => $kept];
        }));
    }

    /**
     * @param ?string $groupedWith la ligne d'historique du premier soin annulé avec celui-ci
     * @return array{Appointment, string} le soin annulé et sa ligne d'historique
     */
    private function cancelOne(PDO $pdo, Appointment $current, string $customerId, DateTimeImmutable $now, ?string $groupedWith): array
    {
        Sql::run($pdo, "UPDATE appointment SET status = 'CANCELLED', cancelledAt = ? WHERE id = ?", [LocalTime::toDatabase($now), $current->id]);
        Sql::run($pdo, "UPDATE package_session SET creditState = 'DECISION_REQUIRED' WHERE appointmentId = ?", [$current->id]);
        Milestones::syncForAppointment($pdo, $current->id);

        $cancelled = Appointment::find($pdo, $current->id) ?? throw new \LogicException('Rendez-vous introuvable.');
        $activityId = AppointmentWriter::recordActivity($pdo, 'CANCELLED', $cancelled);
        $auditId = Audit::write($pdo, 'CUSTOMER', $customerId, 'APPOINTMENT', $cancelled->id, 'CANCELLED', $cancelled->serviceName,
            before: [...self::auditValues($current), 'status' => $current->status],
            after: [...self::auditValues($cancelled), 'activityId' => $activityId, 'status' => $cancelled->status, ...Audit::group($groupedWith)],
        );

        return [$cancelled, $auditId];
    }

    /**
     * Les soins que ce client peut encore déplacer ou annuler avec celui-ci,
     * par heure ; aucun s'il n'est pas à lui, plus confirmé, ou trop proche. Le
     * délai se compte depuis le premier soin.
     *
     * @return list<Appointment>
     */
    public static function changeable(PDO $pdo, string $appointmentId, string $customerId, DateTimeImmutable $now, bool $forUpdate = false): array
    {
        $appointment = Appointment::find($pdo, $appointmentId, $forUpdate);
        if ($appointment === null || $appointment->customerId !== $customerId || $appointment->status !== 'CONFIRMED') {
            return [];
        }
        $members = Visit::ownMembers($pdo, $appointment, $forUpdate);

        return $members !== [] && $now < $members[0]->customerChangeDeadline() ? $members : [];
    }

    /** @return array<string, scalar> */
    private static function auditValues(Appointment $appointment): array
    {
        return Audit::appointmentValues($appointment->startsAt, $appointment->endsAt, $appointment->serviceName, $appointment->durationMinutes, $appointment->priceCents, $appointment->hasRealdeals);
    }

    /**
     * Un chevauchement refusé par la base, au dernier moment, se lit comme un
     * créneau qui vient d'être pris ; une séance qui sortirait de son forfait a
     * son propre motif.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    private function guard(callable $work, ?int $visitIndex = null): mixed
    {
        try {
            return $work();
        } catch (PDOException $exception) {
            if (DatabaseSignal::is($exception, 'appointment_overlap')) {
                throw new ReservationException('SLOT_UNAVAILABLE', $visitIndex);
            }
            if (DatabaseSignal::is($exception, 'customer_package_expired')) {
                throw new ReservationException('PACKAGE_EXPIRED');
            }
            throw $exception;
        }
    }
}
