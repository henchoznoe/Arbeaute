<?php

declare(strict_types=1);

namespace Arbeaute\Admin;

use Arbeaute\Audit\Audit;
use Arbeaute\Database\BookingLock;
use Arbeaute\Database\DatabaseSignal;
use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use Arbeaute\Database\Transaction;
use Arbeaute\Packages\Milestones;
use Arbeaute\Packages\PackageRules;
use Arbeaute\Reservation\Appointment;
use Arbeaute\Reservation\AppointmentWriter;
use Arbeaute\Reservation\Availability\Availability;
use Arbeaute\Reservation\Availability\DayAvailability;
use Arbeaute\Reservation\Availability\PdoWindowLoader;
use Arbeaute\Reservation\Availability\ServiceTimings;
use Arbeaute\Reservation\Availability\Slot;
use Arbeaute\Reservation\Customers;
use Arbeaute\Reservation\LocalTime;
use Arbeaute\Reservation\Visit;
use Arbeaute\Reservation\VisitMover;
use Arbeaute\Support\Id;
use DateTimeImmutable;
use LogicException;
use PDO;
use PDOException;

/**
 * Port de `lib/admin/agenda.ts` et `lib/admin/reschedule.ts` : les rendez-vous
 * qu'Arzu ajoute, modifie, répète, annule ou déplace.
 *
 * Contrairement au site public, Arzu peut placer un rendez-vous hors ouverture
 * ou par-dessus un autre, à condition de le confirmer. Une superposition
 * confirmée est marquée `allowsOverlap` d'après le conflit réellement constaté :
 * déplacer plus tard ce rendez-vous sur une heure libre lève la marque.
 */
final class AdminAppointments
{
    public const int MAX_SERIES_OCCURRENCES = 24;
    public const int MAX_SERIES_INTERVAL_WEEKS = 12;
    private const int MINUTE = 60;

    /**
     * Les deux réserves qu'un horaire peut soulever, constatées d'un coup :
     * Arzu confirme une fois, pas une fois par motif. Ce n'est qu'un préalable
     * d'affichage ; la transaction refait le contrôle des superpositions.
     *
     * @return array{insidePublicHours: bool, conflictTime: string|null}
     */
    public static function placement(PDO $pdo, string $serviceId, DateTimeImmutable $startsAt, ?string $appointmentId = null): array
    {
        $current = $appointmentId === null ? null : Appointment::find($pdo, $appointmentId);
        $service = self::service($pdo, $serviceId, $current) ?? throw new AdminException(AdminException::SERVICE_NOT_FOUND);
        $interval = self::interval($startsAt, $service);
        $conflict = self::firstConflict($pdo, $interval, $appointmentId);

        return [
            'insidePublicHours' => self::insidePublicOpening($pdo, $interval),
            'conflictTime' => $conflict === null ? null : LocalTime::formatSlotTime($conflict),
        ];
    }

    /**
     * Crée ou modifie un rendez-vous. Rend le rendez-vous écrit et, pour une
     * modification, l'heure et le soin d'avant : seul un changement de l'un ou
     * de l'autre justifie d'écrire à la personne.
     *
     * @param array{appointmentId: ?string, customerPackageId: ?string, hasRealdeals: bool, serviceId: string, startsAt: DateTimeImmutable, firstName: ?string, lastName: string, email: string, phone: string, comment: ?string, acknowledgeOverlap: bool, priceCents?: ?int} $input `priceCents` : un prix convenu, à la création seulement
     * @return array{appointment: Appointment, previous: array{startsAt: DateTimeImmutable, serviceId: string}|null}
     */
    public static function save(PDO $pdo, array $input, DateTimeImmutable $now): array
    {
        try {
            return Transaction::run($pdo, static function (PDO $pdo) use ($input, $now): array {
                BookingLock::acquire($pdo);
                $current = null;
                if ($input['appointmentId'] !== null) {
                    $current = Appointment::find($pdo, $input['appointmentId'], forUpdate: true)
                        ?? throw new AdminException(AdminException::NOT_FOUND);
                }
                $service = self::service($pdo, $input['serviceId'], $current);
                if ($service === null || ($service['isArchived'] && $service['id'] !== $current?->serviceId && $input['customerPackageId'] === null)) {
                    throw new AdminException(AdminException::SERVICE_NOT_FOUND);
                }

                $interval = self::interval($input['startsAt'], $service);
                $conflict = self::firstConflict($pdo, $interval, $input['appointmentId']);
                if ($conflict !== null && !$input['acknowledgeOverlap']) {
                    throw new AdminException(AdminException::OVERLAP, LocalTime::formatSlotTime($conflict));
                }

                $customer = Customers::upsert($pdo, $input['firstName'], $input['lastName'], $input['email'], $input['phone'], 'ADMIN');
                if ($input['customerPackageId'] !== null) {
                    // Une séance se rattache à la création, jamais après coup.
                    if ($current !== null) {
                        throw new AdminException(AdminException::PACKAGE_UNAVAILABLE);
                    }
                    self::requirePackageCapacity($pdo, $input['customerPackageId'], $customer->id, $service['id'], [$input['startsAt']], $now);
                }

                if ($current === null) {
                    $id = AppointmentWriter::insertConfirmed($pdo, [
                        'createdAt' => $now,
                        'serviceId' => $service['id'],
                        'customerId' => $customer->id,
                        'serviceName' => $service['name'],
                        'priceCents' => $input['priceCents'] ?? $service['priceCents'],
                        'durationMinutes' => $service['durationMinutes'],
                        'startsAt' => $input['startsAt'],
                        'firstName' => $input['firstName'],
                        'lastName' => $input['lastName'],
                        'email' => $input['email'],
                        'phone' => $input['phone'],
                        'comment' => $input['comment'],
                        'hasRealdeals' => $input['hasRealdeals'] && $input['customerPackageId'] === null,
                        'source' => 'ADMIN',
                        'allowsOverlap' => $conflict !== null,
                    ]);
                    if ($input['customerPackageId'] !== null) {
                        self::attachPackageSession($pdo, $input['customerPackageId'], $id);
                    }
                    $created = self::load($pdo, $id);
                    Audit::write($pdo, 'ADMIN', 'admin', 'APPOINTMENT', $id, 'CREATED', $created->serviceName, after: [
                        'serviceId' => $created->serviceId,
                        ...self::auditValues($created),
                        'status' => $created->status,
                        // Une superposition assumée laisse une trace : c'est une
                        // décision, pas un accident, et elle doit se relire.
                        ...($conflict !== null ? ['allowsOverlap' => true] : []),
                    ]);

                    return ['appointment' => $created, 'previous' => null];
                }

                $before = $current;
                // Changer l'heure ici fait sortir le soin de sa visite.
                $visitId = $input['startsAt'] == $before->startsAt ? $before->visitId : null;
                $bounds = AppointmentWriter::bounds($input['startsAt'], $service['durationMinutes']);
                Sql::run(
                    $pdo,
                    'UPDATE appointment SET serviceId = ?, customerId = ?, serviceNameSnapshot = ?, servicePriceCents = ?, serviceDurationMinutes = ?,
                        startsAt = ?, endsAt = ?,
                        customerFirstName = ?, customerLastName = ?, customerSearchName = ?, customerEmail = ?, customerPhone = ?, comment = ?, allowsOverlap = ?, visitId = ?
                     WHERE id = ?',
                    [
                        $service['id'], $customer->id, $service['name'], $service['priceCents'], $service['durationMinutes'],
                        $bounds['startsAt'], $bounds['endsAt'],
                        $input['firstName'], $input['lastName'], Customers::searchName($input['firstName'], $input['lastName']),
                        $input['email'], $input['phone'], $input['comment'], $conflict !== null ? 1 : 0, $visitId,
                        $before->id,
                    ],
                );
                Milestones::syncForAppointment($pdo, $before->id);
                $updated = self::load($pdo, $before->id, $before->startsAt);
                $identityChanged = self::identityChanged($before, $updated);
                Audit::write(
                    $pdo,
                    'ADMIN',
                    'admin',
                    'APPOINTMENT',
                    $updated->id,
                    'UPDATED',
                    $updated->serviceName,
                    ['serviceId' => $before->serviceId, ...self::auditValues($before)],
                    [
                        'serviceId' => $updated->serviceId,
                        ...self::auditValues($updated),
                        ...($identityChanged ? ['identityChanged' => true] : []),
                        ...($before->comment !== $updated->comment ? ['noteChanged' => true] : []),
                        ...($conflict !== null ? ['allowsOverlap' => true] : []),
                    ],
                );
                if ($visitId !== null) {
                    self::alignVisit($pdo, $before, $updated);
                }

                return ['appointment' => $updated, 'previous' => ['startsAt' => $before->startsAt, 'serviceId' => $before->serviceId]];
            });
        } catch (PDOException $exception) {
            if (DatabaseSignal::is($exception, 'appointment_overlap')) {
                throw new AdminException(AdminException::OVERLAP);
            }
            if (str_starts_with((string) DatabaseSignal::code($exception), 'customer_package')) {
                throw new AdminException(AdminException::PACKAGE_UNAVAILABLE);
            }
            throw $exception;
        }
    }

    /**
     * Plusieurs soins à la suite pour la même personne : une visite, comme
     * quand elle réserve en ligne. Un rendez-vous superposé s'assume soin par
     * soin : seul celui qui en croise un autre porte la marque.
     *
     * @param array{services: non-empty-list<array{serviceId: string, hasRealdeals: bool, priceCents: ?int}>, startsAt: DateTimeImmutable, firstName: ?string, lastName: string, email: string, phone: string, comment: ?string, acknowledgeOverlap: bool} $input
     * @return non-empty-list<Appointment>
     */
    public static function createVisit(PDO $pdo, array $input, DateTimeImmutable $now): array
    {
        try {
            return Transaction::run($pdo, static function (PDO $pdo) use ($input, $now): array {
                BookingLock::acquire($pdo);
                $customer = Customers::upsert($pdo, $input['firstName'], $input['lastName'], $input['email'], $input['phone'], 'ADMIN');
                $visitId = Id::generate();
                $startsAt = $input['startsAt'];
                $created = [];
                foreach ($input['services'] as $choice) {
                    $service = self::service($pdo, $choice['serviceId']);
                    if ($service === null || $service['isArchived']) {
                        throw new AdminException(AdminException::SERVICE_NOT_FOUND);
                    }
                    $interval = self::interval($startsAt, $service);
                    $conflict = self::firstConflict($pdo, $interval, null);
                    if ($conflict !== null && !$input['acknowledgeOverlap']) {
                        throw new AdminException(AdminException::OVERLAP, LocalTime::formatSlotTime($conflict));
                    }
                    $id = AppointmentWriter::insertConfirmed($pdo, [
                        'createdAt' => $now,
                        'serviceId' => $service['id'],
                        'customerId' => $customer->id,
                        'serviceName' => $service['name'],
                        'priceCents' => $choice['priceCents'] ?? $service['priceCents'],
                        'durationMinutes' => $service['durationMinutes'],
                        'startsAt' => $startsAt,
                        'firstName' => $input['firstName'],
                        'lastName' => $input['lastName'],
                        'email' => $input['email'],
                        'phone' => $input['phone'],
                        'comment' => $input['comment'],
                        'hasRealdeals' => $choice['hasRealdeals'],
                        'source' => 'ADMIN',
                        'allowsOverlap' => $conflict !== null,
                        'visitId' => $visitId,
                    ]);
                    $appointment = self::load($pdo, $id);
                    Audit::write($pdo, 'ADMIN', 'admin', 'APPOINTMENT', $id, 'CREATED', $appointment->serviceName, after: [
                        'serviceId' => $appointment->serviceId,
                        ...self::auditValues($appointment),
                        'status' => $appointment->status,
                        ...($conflict !== null ? ['allowsOverlap' => true] : []),
                    ]);
                    $created[] = $appointment;
                    $startsAt = $interval['end'];
                }

                return $created;
            });
        } catch (PDOException $exception) {
            if (DatabaseSignal::is($exception, 'appointment_overlap')) {
                throw new AdminException(AdminException::OVERLAP);
            }
            throw $exception;
        }
    }

    /**
     * Les réserves de chaque soin d'une visite, réunies.
     *
     * @param non-empty-list<string> $serviceIds
     * @return array{insidePublicHours: bool, conflictTime: string|null}
     */
    public static function visitPlacement(PDO $pdo, array $serviceIds, DateTimeImmutable $startsAt): array
    {
        $result = ['insidePublicHours' => true, 'conflictTime' => null];
        foreach ($serviceIds as $serviceId) {
            $service = self::service($pdo, $serviceId) ?? throw new AdminException(AdminException::SERVICE_NOT_FOUND);
            $placement = self::placement($pdo, $serviceId, $startsAt);
            $result = [
                'insidePublicHours' => $result['insidePublicHours'] && $placement['insidePublicHours'],
                'conflictTime' => $result['conflictTime'] ?? $placement['conflictTime'],
            ];
            $startsAt = self::interval($startsAt, $service)['end'];
        }

        return $result;
    }

    /**
     * Une visite n'a jamais deux clients : les coordonnées corrigées d'un soin
     * valent pour tous ses soins confirmés. Si le client change, les autres
     * gardent le leur et quittent la visite, pour y revenir seuls s'ils sont
     * rétablis. La remarque reste propre à chaque soin, sauf quand le client
     * change : elle parle de l'ancien, et celle du soin modifié la remplace.
     */
    private static function alignVisit(PDO $pdo, Appointment $before, Appointment $updated): void
    {
        $customerChanged = $before->customerId !== $updated->customerId;
        if ($customerChanged) {
            Sql::run($pdo, "UPDATE appointment SET visitId = NULL WHERE visitId = ? AND status <> 'CONFIRMED'", [$before->visitId]);
        }
        foreach (Visit::members($pdo, $before, forUpdate: true) as $member) {
            if ($member->id === $updated->id || ($member->customerId === $updated->customerId && !self::identityChanged($member, $updated))) {
                continue;
            }
            $comment = $customerChanged ? $updated->comment : $member->comment;
            Sql::run(
                $pdo,
                'UPDATE appointment SET customerId = ?, customerFirstName = ?, customerLastName = ?, customerSearchName = ?, customerEmail = ?, customerPhone = ?, comment = ? WHERE id = ?',
                [
                    $updated->customerId, $updated->customerFirstName, $updated->customerLastName,
                    Customers::searchName($updated->customerFirstName, $updated->customerLastName),
                    $updated->customerEmail, $updated->customerPhone, $comment, $member->id,
                ],
            );
            $values = ['serviceId' => $member->serviceId, ...self::auditValues($member)];
            Audit::write($pdo, 'ADMIN', 'admin', 'APPOINTMENT', $member->id, 'UPDATED', $member->serviceName, $values, [
                ...$values,
                'identityChanged' => true,
                ...($member->comment !== $comment ? ['noteChanged' => true] : []),
            ]);
        }
    }

    private static function identityChanged(Appointment $before, Appointment $after): bool
    {
        return $before->customerFirstName !== $after->customerFirstName
            || $before->customerLastName !== $after->customerLastName
            || $before->customerEmail !== $after->customerEmail
            || $before->customerPhone !== $after->customerPhone;
    }

    /**
     * Les dates d'une répétition et leurs réserves, sans rien écrire.
     *
     * @param array{serviceId: string, customerPackageId: ?string, date: string, minute: int, occurrenceCount: int, intervalWeeks: int} $input
     * @return array{occurrences: list<array{index: int, date: string, time: string, endsAtTime: string, conflictTime: string|null, outsidePublicHours: bool}>, conflictCount: int, outsidePublicHoursCount: int}
     */
    public static function previewSeries(PDO $pdo, array $input): array
    {
        return self::validateSeries($pdo, $input)['preview'];
    }

    /**
     * Crée toute la répétition, ou rien. Superposer reste un geste à l'unité :
     * une date qui tombe sur un rendez-vous existant refuse toute la série.
     *
     * @param array{serviceId: string, customerPackageId: ?string, hasRealdeals: bool, date: string, minute: int, occurrenceCount: int, intervalWeeks: int, firstName: ?string, lastName: string, email: string, phone: string, comment: ?string, acknowledgeOutsideHours: bool, priceCents?: ?int} $input
     * @return list<Appointment>
     */
    public static function createSeries(PDO $pdo, array $input, DateTimeImmutable $now): array
    {
        try {
            return Transaction::run($pdo, static function (PDO $pdo) use ($input, $now): array {
                BookingLock::acquire($pdo);
                $validation = self::validateSeries($pdo, $input);
                if ($validation['preview']['conflictCount'] > 0) {
                    throw new AdminSeriesException(AdminSeriesException::CONFLICT, $validation['preview']);
                }
                if ($validation['preview']['outsidePublicHoursCount'] > 0 && !$input['acknowledgeOutsideHours']) {
                    throw new AdminSeriesException(AdminSeriesException::OUTSIDE_HOURS, $validation['preview']);
                }
                $service = $validation['service'];
                $customer = Customers::upsert($pdo, $input['firstName'], $input['lastName'], $input['email'], $input['phone'], 'ADMIN');
                if ($input['customerPackageId'] !== null) {
                    self::requirePackageCapacity($pdo, $input['customerPackageId'], $customer->id, $service['id'], $validation['startsAt'], $now);
                }

                $created = [];
                foreach ($validation['startsAt'] as $startsAt) {
                    $id = AppointmentWriter::insertConfirmed($pdo, [
                        'createdAt' => $now,
                        'serviceId' => $service['id'],
                        'customerId' => $customer->id,
                        'serviceName' => $service['name'],
                        'priceCents' => $input['priceCents'] ?? $service['priceCents'],
                        'durationMinutes' => $service['durationMinutes'],
                        'startsAt' => $startsAt,
                        'firstName' => $input['firstName'],
                        'lastName' => $input['lastName'],
                        'email' => $input['email'],
                        'phone' => $input['phone'],
                        'comment' => $input['comment'],
                        'hasRealdeals' => $input['hasRealdeals'] && $input['customerPackageId'] === null,
                        'source' => 'ADMIN',
                    ]);
                    if ($input['customerPackageId'] !== null) {
                        Sql::run($pdo, 'INSERT INTO package_session (id, customerPackageId, appointmentId) VALUES (?, ?, ?)', [Id::generate(), $input['customerPackageId'], $id]);
                    }
                    $appointment = self::load($pdo, $id);
                    Audit::write($pdo, 'ADMIN', 'admin', 'APPOINTMENT', $id, 'CREATED', $appointment->serviceName, after: [
                        'serviceId' => $appointment->serviceId,
                        ...self::auditValues($appointment),
                        'status' => $appointment->status,
                        'series' => true,
                    ]);
                    $created[] = $appointment;
                }
                if ($input['customerPackageId'] !== null) {
                    Milestones::sync($pdo, $input['customerPackageId']);
                }

                return $created;
            });
        } catch (PDOException $exception) {
            if (DatabaseSignal::is($exception, 'appointment_overlap')) {
                throw new AdminSeriesException(AdminSeriesException::CONFLICT, self::previewSeries($pdo, $input));
            }
            if (str_starts_with((string) DatabaseSignal::code($exception), 'customer_package')) {
                throw new AdminException(AdminException::PACKAGE_UNAVAILABLE);
            }
            throw $exception;
        }
    }

    /**
     * Annule un soin confirmé, ou toute sa visite ; une séance de forfait attend
     * la décision d'Arzu.
     *
     * @return array{cancelled: non-empty-list<Appointment>, kept: list<Appointment>}
     */
    public static function cancel(PDO $pdo, string $appointmentId, DateTimeImmutable $now, bool $wholeVisit = false): array
    {
        return Transaction::run($pdo, static function (PDO $pdo) use ($appointmentId, $now, $wholeVisit): array {
            BookingLock::acquire($pdo);
            $target = Appointment::find($pdo, $appointmentId, forUpdate: true);
            if ($target === null || $target->status !== 'CONFIRMED') {
                throw new AdminException(AdminException::NOT_FOUND);
            }
            $cancelled = [];
            $kept = [];
            $groupedWith = null;
            foreach (Visit::ownMembers($pdo, $target, forUpdate: true) as $member) {
                if ($wholeVisit || $member->id === $appointmentId) {
                    [$cancelled[], $auditId] = self::cancelOne($pdo, $member, $now, $groupedWith);
                    $groupedWith ??= $auditId;
                } else {
                    $kept[] = $member;
                }
            }
            if ($cancelled === []) {
                throw new AdminException(AdminException::NOT_FOUND);
            }

            return ['cancelled' => $cancelled, 'kept' => $kept];
        });
    }

    /**
     * @param ?string $groupedWith la ligne d'historique du premier soin annulé avec celui-ci
     * @return array{Appointment, string} le soin annulé et sa ligne d'historique
     */
    private static function cancelOne(PDO $pdo, Appointment $before, DateTimeImmutable $now, ?string $groupedWith): array
    {
        Sql::run($pdo, "UPDATE appointment SET status = 'CANCELLED', cancelledAt = ? WHERE id = ?", [LocalTime::toDatabase($now), $before->id]);
        Sql::run($pdo, "UPDATE package_session SET creditState = 'DECISION_REQUIRED' WHERE appointmentId = ?", [$before->id]);
        Milestones::syncForAppointment($pdo, $before->id);
        $cancelled = self::load($pdo, $before->id);
        $auditId = Audit::write(
            $pdo,
            'ADMIN',
            'admin',
            'APPOINTMENT',
            $before->id,
            'CANCELLED',
            $cancelled->serviceName,
            [...self::auditValues($before), 'status' => $before->status],
            [...self::auditValues($cancelled), 'status' => $cancelled->status, ...Audit::group($groupedWith)],
        );

        return [$cancelled, $auditId];
    }

    /**
     * Les heures libres où déplacer un soin ou une visite, sans l'arrivée
     * actuelle ; elle reste proposée si les soins ne se suivent pas exactement,
     * pour pouvoir les resserrer.
     *
     * @param non-empty-list<Appointment> $members par heure
     * @return array<string, DayAvailability>
     */
    public static function rescheduleDays(PDO $pdo, array $members, string $fromDateKey, string $toDateKey, DateTimeImmutable $now): array
    {
        $first = $members[0];
        $timings = array_map(static fn (Appointment $member): ServiceTimings => $member->timingsFromSnapshot(), $members);
        $current = LocalTime::toIso($first->startsAt);
        foreach (Visit::offsets($timings) as $index => $offset) {
            if ($members[$index]->startsAt != $first->startsAt->modify("+{$offset} minutes")) {
                $current = null;
            }
        }

        return array_map(
            static fn (DayAvailability $day): DayAvailability => new DayAvailability(
                $day->state,
                array_values(array_filter($day->slots, static fn (Slot $slot): bool => $slot->startsAt !== $current)),
            ),
            (new Availability(new PdoWindowLoader($pdo)))->adminAvailabilityByDate(
                array_column($members, 'id'),
                $first->serviceId,
                Visit::timings($timings),
                $fromDateKey,
                $toDateKey,
                $now,
            ),
        );
    }

    /**
     * Les heures libres pour un nouveau rendez-vous, soins à la suite ; `null`
     * si l'un d'eux n'existe pas.
     *
     * @param non-empty-list<string> $serviceIds
     * @return array<string, DayAvailability>|null
     */
    public static function freeDays(PDO $pdo, array $serviceIds, string $fromDateKey, string $toDateKey, DateTimeImmutable $now): ?array
    {
        $timings = [];
        foreach ($serviceIds as $serviceId) {
            $service = self::service($pdo, $serviceId);
            if ($service === null) {
                return null;
            }
            $timings[] = new ServiceTimings($service['durationMinutes']);
        }

        return (new Availability(new PdoWindowLoader($pdo)))->adminAvailabilityByDate(
            [],
            $serviceIds[0],
            Visit::timings($timings),
            $fromDateKey,
            $toDateKey,
            $now,
        );
    }

    /**
     * Déplace vers une des heures proposées. `expectedStartsAt` refuse un
     * déplacement fait sur un écran périmé ; l'heure est revérifiée sous le
     * verrou de réservation, et la marque de superposition tombe.
     *
     * Pour toute la visite, `startsAt` est l'heure d'arrivée ; un soin déplacé
     * seul quitte la visite.
     *
     * @return non-empty-list<Appointment> avec `previousStartsAt`
     */
    public static function reschedule(PDO $pdo, string $appointmentId, DateTimeImmutable $expectedStartsAt, DateTimeImmutable $startsAt, DateTimeImmutable $now, bool $wholeVisit = false): array
    {
        try {
            return Transaction::run($pdo, static function (PDO $pdo) use ($appointmentId, $expectedStartsAt, $startsAt, $now, $wholeVisit): array {
                BookingLock::acquire($pdo);
                $current = Appointment::find($pdo, $appointmentId, forUpdate: true);
                if ($current === null || $current->status !== 'CONFIRMED' || $current->startsAt != $expectedStartsAt) {
                    throw new AdminException(AdminException::CHANGED);
                }
                if (!$wholeVisit && $current->visitId !== null) {
                    Sql::run($pdo, 'UPDATE appointment SET visitId = NULL WHERE id = ?', [$current->id]);
                    $current = self::load($pdo, $current->id);
                }
                // Hors d'une visite, le soin est son seul membre.
                $members = Visit::ownMembers($pdo, $current, forUpdate: true);
                if ($members === []) {
                    throw new AdminException(AdminException::CHANGED);
                }
                $dateKey = LocalTime::localDateKey($startsAt);
                $slots = self::rescheduleDays($pdo, $members, $dateKey, $dateKey, $now)[$dateKey]->slots ?? [];
                if (!AppointmentWriter::offers($slots, $startsAt)) {
                    throw new AdminException(AdminException::UNAVAILABLE);
                }
                $visit = VisitMover::apply($pdo, $members, $startsAt, clearOverlap: true);
                $groupedWith = null;
                foreach ($visit as $index => $moved) {
                    $auditId = Audit::write(
                        $pdo,
                        'ADMIN',
                        'admin',
                        'APPOINTMENT',
                        $moved->id,
                        'RESCHEDULED',
                        $moved->serviceName,
                        ['startsAt' => LocalTime::toIso($members[$index]->startsAt), 'endsAt' => LocalTime::toIso($members[$index]->endsAt)],
                        [...self::auditValues($moved), ...Audit::group($groupedWith)],
                    );
                    $groupedWith ??= $auditId;
                }

                return $visit;
            });
        } catch (PDOException $exception) {
            if (DatabaseSignal::is($exception, 'appointment_overlap')) {
                throw new AdminException(AdminException::UNAVAILABLE);
            }
            if (DatabaseSignal::is($exception, 'customer_package_expired')) {
                throw new AdminException(AdminException::PACKAGE_UNAVAILABLE);
            }
            throw $exception;
        }
    }

    /**
     * @param array{serviceId: string, customerPackageId: ?string, date: string, minute: int, occurrenceCount: int, intervalWeeks: int} $input
     * @return array{preview: array{occurrences: list<array{index: int, date: string, time: string, endsAtTime: string, conflictTime: string|null, outsidePublicHours: bool}>, conflictCount: int, outsidePublicHoursCount: int}, service: array{id: string, name: string, priceCents: int, durationMinutes: int, isArchived: bool}, startsAt: list<DateTimeImmutable>}
     */
    private static function validateSeries(PDO $pdo, array $input): array
    {
        $service = self::service($pdo, $input['serviceId']);
        if ($service === null || ($service['isArchived'] && $input['customerPackageId'] === null)) {
            throw new AdminException(AdminException::SERVICE_NOT_FOUND);
        }
        if ($input['occurrenceCount'] < 2 || $input['occurrenceCount'] > self::MAX_SERIES_OCCURRENCES
            || $input['intervalWeeks'] < 1 || $input['intervalWeeks'] > self::MAX_SERIES_INTERVAL_WEEKS) {
            throw new AdminException(AdminException::INVALID_SERIES);
        }
        $startsAt = [];
        for ($index = 0; $index < $input['occurrenceCount']; $index++) {
            $startsAt[] = LocalTime::localDateMinuteToUtc(LocalTime::addLocalDays($input['date'], $index * $input['intervalWeeks'] * 7), $input['minute']);
        }

        $occurrences = [];
        foreach ($startsAt as $index => $start) {
            $interval = self::interval($start, $service);
            $conflict = self::firstConflict($pdo, $interval, null);
            $occurrences[] = [
                'index' => $index + 1,
                'date' => LocalTime::localDateKey($start),
                'time' => LocalTime::formatSlotTime($start),
                'endsAtTime' => LocalTime::formatSlotTime($start->modify(sprintf('+%d seconds', $service['durationMinutes'] * self::MINUTE))),
                'conflictTime' => $conflict === null ? null : LocalTime::formatSlotTime($conflict),
                'outsidePublicHours' => !self::insidePublicOpening($pdo, $interval),
            ];
        }

        return [
            'service' => $service,
            'startsAt' => $startsAt,
            'preview' => [
                'occurrences' => $occurrences,
                'conflictCount' => count(array_filter($occurrences, static fn (array $o): bool => $o['conflictTime'] !== null)),
                'outsidePublicHoursCount' => count(array_filter($occurrences, static fn (array $o): bool => $o['outsidePublicHours'])),
            ],
        ];
    }

    /**
     * Le forfait est actif, au client, prévoit ce soin, garde assez de crédits
     * et sa validité couvre chaque nouvelle séance. Les triggers de
     * `package_session` refont ce contrôle en dernier recours.
     *
     * @param list<DateTimeImmutable> $startsAt
     */
    private static function requirePackageCapacity(PDO $pdo, string $customerPackageId, string $customerId, string $serviceId, array $startsAt, DateTimeImmutable $now): void
    {
        $item = Sql::rows($pdo, 'SELECT * FROM customer_package WHERE id = ? FOR UPDATE', [$customerPackageId])[0] ?? null;
        $allowed = Sql::int($pdo, 'SELECT COUNT(*) FROM customer_package_service WHERE customerPackageId = ? AND serviceId = ?', [$customerPackageId, $serviceId]) > 0;
        $used = Sql::int($pdo, "SELECT COUNT(*) FROM package_session WHERE customerPackageId = ? AND creditState <> 'RETURNED'", [$customerPackageId]);
        if ($item === null || Row::string($item, 'status') !== 'ACTIVE' || Row::string($item, 'customerId') !== $customerId || !$allowed
            || $used + count($startsAt) > Row::int($item, 'sessionCountSnapshot') || $startsAt === []) {
            throw new AdminException(AdminException::PACKAGE_UNAVAILABLE);
        }
        $validityStartsAt = Row::nullableString($item, 'validityStartsAt');
        $firstNew = $startsAt[0];
        $start = $validityStartsAt === null ? $firstNew : min(LocalTime::fromDatabase($validityStartsAt), $firstNew);
        $override = Row::nullableString($item, 'expiresAtOverride');
        $expiry = PackageRules::expiry($start, Row::int($item, 'validityMonthsSnapshot'), $override === null ? null : LocalTime::fromDatabase($override));
        foreach ($startsAt as $start) {
            if ($start <= $now || ($expiry !== null && $start > $expiry)) {
                throw new AdminException(AdminException::PACKAGE_UNAVAILABLE);
            }
        }
    }

    private static function attachPackageSession(PDO $pdo, string $customerPackageId, string $appointmentId): void
    {
        Sql::run($pdo, 'INSERT INTO package_session (id, customerPackageId, appointmentId) VALUES (?, ?, ?)', [Id::generate(), $customerPackageId, $appointmentId]);
        Milestones::sync($pdo, $customerPackageId);
    }

    /**
     * Le soin du catalogue. Un rendez-vous qui garde son soin garde aussi le
     * nom, le prix et les durées promis à la réservation.
     *
     * @return array{id: string, name: string, priceCents: int, durationMinutes: int, isArchived: bool}|null
     */
    private static function service(PDO $pdo, string $serviceId, ?Appointment $current = null): ?array
    {
        $row = Sql::rows($pdo, 'SELECT id, name, priceCents, durationMinutes, isArchived FROM service WHERE id = ?', [$serviceId])[0] ?? null;

        if ($row === null) {
            return null;
        }
        $booked = $current?->serviceId === $serviceId ? $current : null;

        return [
            'id' => Row::string($row, 'id'),
            'name' => $booked->serviceName ?? Row::string($row, 'name'),
            'priceCents' => $booked->priceCents ?? Row::int($row, 'priceCents'),
            'durationMinutes' => $booked->durationMinutes ?? Row::int($row, 'durationMinutes'),
            'isArchived' => Row::bool($row, 'isArchived'),
        ];
    }

    /**
     * @param array{durationMinutes: int} $service
     * @return array{start: DateTimeImmutable, end: DateTimeImmutable}
     */
    private static function interval(DateTimeImmutable $startsAt, array $service): array
    {
        return [
            'start' => $startsAt,
            'end' => $startsAt->modify(sprintf('+%d seconds', $service['durationMinutes'] * self::MINUTE)),
        ];
    }

    /**
     * Le début du premier rendez-vous confirmé qui chevauche, ou `null`.
     *
     * @param array{start: DateTimeImmutable, end: DateTimeImmutable} $interval
     */
    private static function firstConflict(PDO $pdo, array $interval, ?string $exceptId): ?DateTimeImmutable
    {
        $row = Sql::rows(
            $pdo,
            "SELECT startsAt FROM appointment WHERE status = 'CONFIRMED' AND id <> ? AND startsAt < ? AND endsAt > ? ORDER BY startsAt LIMIT 1",
            [$exceptId ?? '', LocalTime::toDatabase($interval['end']), LocalTime::toDatabase($interval['start'])],
        )[0] ?? null;

        return $row === null ? null : LocalTime::fromDatabase(Row::string($row, 'startsAt'));
    }

    /**
     * Port d'`isInsidePublicOpening` : l'occupation tient entière dans une
     * ouverture (horaire de la semaine ou ouverture exceptionnelle), sans
     * toucher une fermeture.
     *
     * @param array{start: DateTimeImmutable, end: DateTimeImmutable} $interval
     */
    private static function insidePublicOpening(PDO $pdo, array $interval): bool
    {
        $dateKey = LocalTime::localDateKey($interval['start']);
        $bounds = LocalTime::localDayBounds($dateKey);
        $openings = [];
        foreach (Sql::rows($pdo, 'SELECT startMinute, endMinute FROM weekly_availability WHERE dayOfWeek = ?', [LocalTime::localDayOfWeek($dateKey)]) as $range) {
            $openings[] = [LocalTime::localDateMinuteToUtc($dateKey, Row::int($range, 'startMinute')), LocalTime::localDateMinuteToUtc($dateKey, Row::int($range, 'endMinute'))];
        }
        $exceptions = Sql::rows(
            $pdo,
            'SELECT type, startsAt, endsAt FROM availability_exception WHERE startsAt < ? AND endsAt > ?',
            [LocalTime::toDatabase(max($bounds['end'], $interval['end'])), LocalTime::toDatabase(min($bounds['start'], $interval['start']))],
        );
        foreach ($exceptions as $exception) {
            $period = [LocalTime::fromDatabase(Row::string($exception, 'startsAt')), LocalTime::fromDatabase(Row::string($exception, 'endsAt'))];
            if (Row::string($exception, 'type') === 'UNAVAILABLE') {
                if ($period[0] < $interval['end'] && $period[1] > $interval['start']) {
                    return false;
                }
            } else {
                $openings[] = $period;
            }
        }

        usort($openings, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
        $merged = [];
        foreach ($openings as [$start, $end]) {
            if ($start >= $end) {
                continue;
            }
            $last = count($merged) - 1;
            if ($last >= 0 && $start <= $merged[$last][1]) {
                $merged[$last][1] = max($merged[$last][1], $end);
            } else {
                $merged[] = [$start, $end];
            }
        }
        foreach ($merged as [$start, $end]) {
            if ($interval['start'] >= $start && $interval['end'] <= $end) {
                return true;
            }
        }

        return false;
    }

    private static function load(PDO $pdo, string $id, ?DateTimeImmutable $previousStartsAt = null): Appointment
    {
        $row = Sql::rows($pdo, 'SELECT a.*, c.name AS categoryName FROM appointment a JOIN service s ON s.id = a.serviceId LEFT JOIN service_category c ON c.id = s.categoryId WHERE a.id = ?', [$id])[0]
            ?? throw new LogicException('Rendez-vous introuvable après écriture.');

        return Appointment::fromRow($row, $previousStartsAt);
    }

    /** @return array<string, scalar> */
    private static function auditValues(Appointment $appointment): array
    {
        return Audit::appointmentValues($appointment->startsAt, $appointment->endsAt, $appointment->serviceName, $appointment->durationMinutes, $appointment->priceCents, $appointment->hasRealdeals);
    }
}
