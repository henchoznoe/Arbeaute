<?php

declare(strict_types=1);

namespace Arbeaute\Reservation;

use Arbeaute\Audit\Audit;
use Arbeaute\Database\BookingLock;
use Arbeaute\Database\DatabaseSignal;
use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use Arbeaute\Database\Transaction;
use Arbeaute\Notifications\Notifier;
use Arbeaute\Reservation\Availability\Availability;
use Arbeaute\Reservation\Availability\PdoWindowLoader;
use Arbeaute\Reservation\Availability\WindowRequest;
use Arbeaute\Support\Id;
use DateTimeImmutable;
use LogicException;
use PDO;
use PDOException;

/**
 * Port de `lib/reservation/late-requests.ts`.
 *
 * Une demande n'est pas un rendez-vous : elle vit dans sa propre table, hors du
 * contrôle anti-chevauchement. Deux personnes peuvent demander la même heure ;
 * c'est l'acceptation qui tranche, et le contrôle protège alors l'écriture du
 * rendez-vous.
 */
final readonly class LateRequests
{
    /** Au-delà, la personne encombre l'attention d'Arzu plutôt qu'elle ne réserve. */
    public const int MAX_PENDING_PER_CUSTOMER = 2;

    public function __construct(private PDO $pdo)
    {
    }

    /**
     * Revérifie, à l'instant de l'écriture, que l'heure est bien de celles qui
     * ne se réservent pas en ligne : une heure ordinaire doit passer par la
     * réservation normale et ses garanties.
     *
     * @param array{serviceId: string, requestedStartsAt: DateTimeImmutable, hasRealdeals?: bool, firstName: ?string, lastName: string, email: string, phone: string, comment: ?string} $input
     * @return array{request: LateRequest, customer: Customer}
     */
    public function create(array $input, DateTimeImmutable $now): array
    {
        $settings = BookingSettings::load($this->pdo);
        if (!$settings->lateRequestsEnabled) {
            throw new LateRequestException('REQUESTS_DISABLED');
        }
        $withRealdeals = $input['hasRealdeals'] ?? false;

        return Transaction::run($this->pdo, function (PDO $pdo) use ($input, $now, $settings, $withRealdeals): array {
            $service = BookableService::find($pdo, $input['serviceId'], $withRealdeals)
                ?? throw new LateRequestException($withRealdeals ? 'REALDEALS_UNAVAILABLE' : 'SLOT_NOT_ON_REQUEST');
            $dateKey = LocalTime::localDateKey($input['requestedStartsAt']);
            if ($withRealdeals && !Realdeals::acceptsOn($service->realdealsValidUntil, $dateKey)) {
                throw new LateRequestException('REALDEALS_UNAVAILABLE');
            }

            $slots = (new Availability(new PdoWindowLoader($pdo)))->slotsForDay(new WindowRequest($service->id, $dateKey, $dateKey, timings: $service->timings()), $now, $settings);
            if (!AppointmentWriter::offers($slots, $input['requestedStartsAt'], onRequest: true)) {
                throw new LateRequestException('SLOT_NOT_ON_REQUEST');
            }

            $customer = Customers::upsert($pdo, $input['firstName'], $input['lastName'], $input['email'], $input['phone']);
            $pending = Sql::int($pdo, "SELECT COUNT(*) FROM appointment_request r WHERE r.customerId = ? AND r.status = 'PENDING' AND " . LateRequest::ANSWER_BY_SQL . ' > ? FOR UPDATE', [$customer->id, LocalTime::toDatabase($now)]);
            if ($pending >= self::MAX_PENDING_PER_CUSTOMER) {
                throw new LateRequestException('TOO_MANY_PENDING');
            }

            $id = Id::generate();
            Sql::run(
                $pdo,
                'INSERT INTO appointment_request (id, serviceId, customerId, requestedStartsAt, serviceNameSnapshot, servicePriceCents, hasRealdeals, realdealsValidUntil,
                    serviceDurationMinutes, comment, createdAt)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $id, $service->id, $customer->id, LocalTime::toDatabase($input['requestedStartsAt']), $service->name, $service->priceCents,
                    $withRealdeals ? 1 : 0, $withRealdeals ? $service->realdealsValidUntil : null,
                    $service->durationMinutes, $input['comment'], LocalTime::toDatabase($now),
                ],
            );
            $request = LateRequest::find($pdo, $id) ?? throw new LogicException('Demande introuvable après écriture.');
            Audit::write($pdo, 'CUSTOMER', $customer->id, 'APPOINTMENT_REQUEST', $id, 'CREATED', $request->serviceName, after: [
                'serviceId' => $request->serviceId,
                'requestedStartsAt' => LocalTime::toIso($request->requestedStartsAt),
                'durationMinutes' => $request->durationMinutes,
                'priceCents' => $request->priceCents,
                'status' => $request->status,
            ]);

            return ['request' => $request, 'customer' => $customer];
        });
    }

    /**
     * Accepte la demande et crée le rendez-vous qu'elle appelait. Le délai de
     * réservation ne s'applique plus : c'est justement ce qu'Arzu accorde. Si
     * l'heure a été prise entre-temps, l'écriture échoue et la demande reste
     * en attente.
     *
     * @return array{request: LateRequest, appointment: Appointment}
     */
    public function accept(string $requestId, DateTimeImmutable $now): array
    {
        try {
            return Transaction::run($this->pdo, function (PDO $pdo) use ($requestId, $now): array {
                BookingLock::acquire($pdo);
                $request = LateRequest::find($pdo, $requestId, forUpdate: true) ?? throw new LateRequestException('REQUEST_NOT_FOUND');
                // Une seconde acceptation ne doit pas créer un second rendez-vous.
                if ($request->status !== 'PENDING') {
                    throw new LateRequestException('ALREADY_DECIDED');
                }
                if ($request->isExpired($now)) {
                    throw new LateRequestException('EXPIRED');
                }
                $customer = Customers::find($pdo, $request->customerId) ?? throw new LateRequestException('REQUEST_NOT_FOUND');

                $appointmentId = AppointmentWriter::insertConfirmed($pdo, [
                    'createdAt' => $now,
                    'serviceId' => $request->serviceId,
                    'customerId' => $customer->id,
                    'serviceName' => $request->serviceName,
                    'priceCents' => $request->priceCents,
                    'durationMinutes' => $request->durationMinutes,
                    'startsAt' => $request->requestedStartsAt,
                    'firstName' => $customer->firstName,
                    'lastName' => $customer->lastName,
                    'email' => $customer->email,
                    'phone' => $customer->phone,
                    'comment' => $request->comment,
                    'hasRealdeals' => $request->hasRealdeals,
                    'realdealsValidUntil' => $request->realdealsValidUntil,
                ]);
                $appointment = Appointment::find($pdo, $appointmentId) ?? throw new LogicException('Rendez-vous introuvable après écriture.');
                $activityId = AppointmentWriter::recordActivity($pdo, 'CREATED', $appointment);
                Sql::run($pdo, "UPDATE appointment_request SET status = 'ACCEPTED', decidedAt = ?, appointmentId = ? WHERE id = ?", [LocalTime::toDatabase($now), $appointmentId, $request->id]);
                $updated = LateRequest::find($pdo, $request->id) ?? throw new LogicException('Demande introuvable.');
                Audit::write($pdo, 'ADMIN', 'admin', 'APPOINTMENT_REQUEST', $request->id, 'ACCEPTED', $request->serviceName,
                    before: ['status' => $request->status],
                    after: [
                        'activityId' => $activityId,
                        'status' => $updated->status,
                        'requestedStartsAt' => LocalTime::toIso($request->requestedStartsAt),
                        'durationMinutes' => $request->durationMinutes,
                        'priceCents' => $request->priceCents,
                    ],
                );

                return ['request' => $updated, 'appointment' => $appointment];
            });
        } catch (PDOException $exception) {
            if (DatabaseSignal::is($exception, 'appointment_overlap')) {
                throw new LateRequestException('OVERLAP');
            }
            throw $exception;
        }
    }

    public function decline(string $requestId, ?string $declineReason, DateTimeImmutable $now): LateRequest
    {
        return $this->close($requestId, 'DECLINED', $now, declineReason: $declineReason);
    }

    /** Une personne ne retire que ses propres demandes. */
    public function withdraw(string $requestId, string $customerId, DateTimeImmutable $now): LateRequest
    {
        return $this->close($requestId, 'WITHDRAWN', $now, customerId: $customerId);
    }

    /** Les demandes qui attendent une réponse, pour le compteur de l'administration. */
    public function pendingCount(DateTimeImmutable $now): int
    {
        return Sql::int($this->pdo, "SELECT COUNT(*) FROM appointment_request r WHERE r.status = 'PENDING' AND " . LateRequest::ANSWER_BY_SQL . ' > ?', [LocalTime::toDatabase($now)]);
    }

    /** @return list<LateRequest> celles qui attendent encore une réponse */
    public function pendingForCustomer(string $customerId, DateTimeImmutable $now): array
    {
        return array_map(
            LateRequest::fromRow(...),
            Sql::rows(
                $this->pdo,
                "SELECT r.*, c.name AS categoryName FROM appointment_request r
                   JOIN service s ON s.id = r.serviceId LEFT JOIN service_category c ON c.id = s.categoryId
                  WHERE r.customerId = ? AND r.status = 'PENDING' AND " . LateRequest::ANSWER_BY_SQL . ' > ? ORDER BY r.requestedStartsAt',
                [$customerId, LocalTime::toDatabase($now)],
            ),
        );
    }

    /**
     * Clôt les demandes restées sans réponse et prévient chaque personne. Le
     * message entre dans la file avec la clôture : ni l'un sans l'autre, ni
     * deux fois.
     */
    public function expireDue(DateTimeImmutable $now, Notifier $notifier): int
    {
        $due = Sql::rows($this->pdo, "SELECT r.id FROM appointment_request r WHERE r.status = 'PENDING' AND " . LateRequest::ANSWER_BY_SQL . ' <= ?', [LocalTime::toDatabase($now)]);
        $closed = 0;
        foreach ($due as $row) {
            $closed += Transaction::run($this->pdo, function (PDO $pdo) use ($row, $now, $notifier): int {
                // Arzu a pu répondre depuis la lecture.
                $request = LateRequest::find($pdo, Row::string($row, 'id'), forUpdate: true);
                if ($request === null || !$request->isExpired($now)) {
                    return 0;
                }
                Sql::run($pdo, "UPDATE appointment_request SET status = 'EXPIRED' WHERE id = ?", [$request->id]);
                $customer = Customers::find($pdo, $request->customerId);
                // Coordonnées effacées : l'adresse enregistrée est factice.
                $reachable = Sql::int($pdo, 'SELECT COUNT(*) FROM customer WHERE id = ? AND anonymizedAt IS NULL', [$request->customerId]) === 1;
                if ($customer !== null && $reachable) {
                    $notifier->lateRequestExpired($request, $customer->email, $customer->firstName, $customer->lastName);
                }

                return 1;
            });
        }

        return $closed;
    }

    /** Refus ou retrait : une seule écriture, pas de rendez-vous, pas de créneau. */
    private function close(string $requestId, string $outcome, DateTimeImmutable $now, ?string $declineReason = null, ?string $customerId = null): LateRequest
    {
        return Transaction::run($this->pdo, function (PDO $pdo) use ($requestId, $outcome, $now, $declineReason, $customerId): LateRequest {
            $request = LateRequest::find($pdo, $requestId, forUpdate: true);
            if ($request === null || ($customerId !== null && $request->customerId !== $customerId)) {
                throw new LateRequestException('REQUEST_NOT_FOUND');
            }
            if ($request->status !== 'PENDING') {
                throw new LateRequestException('ALREADY_DECIDED');
            }

            Sql::run($pdo, 'UPDATE appointment_request SET status = ?, decidedAt = ?, declineReason = ? WHERE id = ?', [$outcome, LocalTime::toDatabase($now), $declineReason, $request->id]);
            $updated = LateRequest::find($pdo, $request->id) ?? throw new LogicException('Demande introuvable.');
            $declined = $outcome === 'DECLINED';
            Audit::write($pdo, $declined ? 'ADMIN' : 'CUSTOMER', $declined ? 'admin' : $request->customerId, 'APPOINTMENT_REQUEST', $request->id, $declined ? 'DECLINED' : 'CANCELLED', $request->serviceName,
                before: ['status' => $request->status],
                after: ['status' => $updated->status, 'declineReason' => $updated->declineReason],
            );

            return $updated;
        });
    }
}
