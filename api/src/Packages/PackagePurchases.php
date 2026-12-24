<?php

declare(strict_types=1);

namespace Arbeaute\Packages;

use Arbeaute\Audit\Audit;
use Arbeaute\Database\BookingLock;
use Arbeaute\Database\DatabaseSignal;
use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use Arbeaute\Database\Transaction;
use Arbeaute\Reservation\Appointment;
use Arbeaute\Reservation\AppointmentWriter;
use Arbeaute\Reservation\Availability\Availability;
use Arbeaute\Reservation\Availability\PdoWindowLoader;
use Arbeaute\Reservation\Availability\WindowRequest;
use Arbeaute\Reservation\BookingSettings;
use Arbeaute\Reservation\Customer;
use Arbeaute\Reservation\Customers;
use Arbeaute\Reservation\LocalTime;
use Arbeaute\Support\Id;
use DateTimeImmutable;
use LogicException;
use PDO;
use PDOException;

/**
 * Port de `lib/packages/purchase.ts` : vendre un forfait avec sa première
 * séance, puis réserver les suivantes. La vente garde une copie figée de
 * l'offre ; la modifier ensuite ne change jamais une promesse déjà faite.
 */
final readonly class PackagePurchases
{
    public function __construct(private PDO $pdo)
    {
    }

    /**
     * @param array{packageId: string, serviceId: string, startsAt: DateTimeImmutable, installmentCount: int, firstName: ?string, lastName: string, email: string, phone: string, comment: ?string} $input
     * @return array{appointment: Appointment, customer: Customer, customerPackageId: string}
     */
    public function purchaseWithFirstAppointment(array $input, DateTimeImmutable $now): array
    {
        if (!PackageRules::isInstallmentCount($input['installmentCount'])) {
            throw new PackagePurchaseException('PACKAGE_UNAVAILABLE');
        }
        $settings = BookingSettings::load($this->pdo);

        return $this->guard(fn (): array => Transaction::run($this->pdo, function (PDO $pdo) use ($input, $now, $settings): array {
            BookingLock::acquire($pdo);
            $offer = Sql::rows($pdo, 'SELECT id, name, priceCents, sessionCount, validityMonths FROM package WHERE id = ? AND isVisible = 1 AND isArchived = 0', [$input['packageId']])[0]
                ?? throw new PackagePurchaseException('PACKAGE_UNAVAILABLE');
            $serviceIds = array_map(
                static fn (array $row): string => Row::string($row, 'serviceId'),
                Sql::rows($pdo, 'SELECT serviceId FROM package_service WHERE packageId = ? ORDER BY sortOrder', [$input['packageId']]),
            );
            if (!in_array($input['serviceId'], $serviceIds, true)) {
                throw new PackagePurchaseException('SERVICE_NOT_ALLOWED');
            }
            $service = self::sellableService($pdo, $input['serviceId']) ?? throw new PackagePurchaseException('SERVICE_NOT_ALLOWED');

            $dateKey = LocalTime::localDateKey($input['startsAt']);
            $slots = (new Availability(new PdoWindowLoader($pdo)))->slotsForDay(new WindowRequest($service['id'], $dateKey, $dateKey), $now, $settings);
            if (!AppointmentWriter::offers($slots, $input['startsAt'])) {
                throw new PackagePurchaseException('SLOT_UNAVAILABLE');
            }

            $customer = Customers::upsert($pdo, $input['firstName'], $input['lastName'], $input['email'], $input['phone']);
            $appointmentId = AppointmentWriter::insertConfirmed($pdo, [
                'createdAt' => $now,
                ...self::serviceSnapshot($service),
                'customerId' => $customer->id,
                'startsAt' => $input['startsAt'],
                'firstName' => $input['firstName'],
                'lastName' => $input['lastName'],
                'email' => $input['email'],
                'phone' => $input['phone'],
                'comment' => $input['comment'],
            ]);

            $customerPackageId = Id::generate();
            Sql::run(
                $pdo,
                'INSERT INTO customer_package (id, packageId, customerId, packageNameSnapshot, packagePriceCents, sessionCountSnapshot, validityMonthsSnapshot, installmentCount, validityStartsAt, revenueAppointmentId)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $customerPackageId, Row::string($offer, 'id'), $customer->id, Row::string($offer, 'name'), Row::int($offer, 'priceCents'),
                    Row::int($offer, 'sessionCount'), Row::int($offer, 'validityMonths'), $input['installmentCount'],
                    LocalTime::toDatabase($input['startsAt']), $appointmentId,
                ],
            );
            foreach ($serviceIds as $serviceId) {
                Sql::run($pdo, 'INSERT INTO customer_package_service (customerPackageId, serviceId) VALUES (?, ?)', [$customerPackageId, $serviceId]);
            }
            Sql::run($pdo, 'INSERT INTO package_session (id, customerPackageId, appointmentId) VALUES (?, ?, ?)', [Id::generate(), $customerPackageId, $appointmentId]);

            $appointment = Appointment::find($pdo, $appointmentId) ?? throw new LogicException('Rendez-vous introuvable après écriture.');
            $activityId = AppointmentWriter::recordActivity($pdo, 'CREATED', $appointment);
            Audit::write($pdo, 'CUSTOMER', $customer->id, 'CUSTOMER_PACKAGE', $customerPackageId, 'CREATED', Row::string($offer, 'name'), after: [
                'packageId' => Row::string($offer, 'id'),
                'installmentCount' => $input['installmentCount'],
                'appointmentId' => $appointmentId,
                ...Audit::appointmentValues($appointment->startsAt, $appointment->endsAt, $appointment->serviceName, $appointment->durationMinutes, $appointment->priceCents),
                'activityId' => $activityId,
            ]);

            return ['appointment' => $appointment, 'customer' => $customer, 'customerPackageId' => $customerPackageId];
        }));
    }

    /**
     * Réserve une nouvelle séance sur un forfait déjà ouvert. Les heures « sur
     * demande » ne s'y appliquent pas : une séance se réserve ou ne se réserve pas.
     *
     * @param array{customerPackageId: string, customerId: string, serviceId: string, startsAt: DateTimeImmutable, comment: ?string} $input
     * @return array{appointment: Appointment, customer: Customer}
     */
    public function bookSession(array $input, DateTimeImmutable $now): array
    {
        $settings = BookingSettings::load($this->pdo)->withoutLateRequests();

        return $this->guard(fn (): array => Transaction::run($this->pdo, function (PDO $pdo) use ($input, $now, $settings): array {
            BookingLock::acquire($pdo);
            $sold = Sql::rows(
                $pdo,
                "SELECT id, packageNameSnapshot, sessionCountSnapshot, validityMonthsSnapshot, validityStartsAt, expiresAtOverride
                   FROM customer_package WHERE id = ? AND customerId = ? AND status = 'ACTIVE' FOR UPDATE",
                [$input['customerPackageId'], $input['customerId']],
            )[0] ?? throw new PackagePurchaseException('PACKAGE_UNAVAILABLE');

            $used = Sql::int($pdo, "SELECT COUNT(*) FROM package_session WHERE customerPackageId = ? AND creditState <> 'RETURNED'", [$input['customerPackageId']]);
            if ($used >= Row::int($sold, 'sessionCountSnapshot')) {
                throw new PackagePurchaseException('PACKAGE_UNAVAILABLE');
            }
            $validityStartsAt = Row::nullableString($sold, 'validityStartsAt');
            $override = Row::nullableString($sold, 'expiresAtOverride');
            $expiry = PackageRules::expiry(
                $validityStartsAt === null ? null : LocalTime::fromDatabase($validityStartsAt),
                Row::int($sold, 'validityMonthsSnapshot'),
                $override === null ? null : LocalTime::fromDatabase($override),
            );
            if ($expiry !== null && $input['startsAt'] > $expiry) {
                throw new PackagePurchaseException('PACKAGE_UNAVAILABLE');
            }

            $allowed = Sql::int($pdo, 'SELECT COUNT(*) FROM customer_package_service WHERE customerPackageId = ? AND serviceId = ?', [$input['customerPackageId'], $input['serviceId']]) > 0;
            $service = $allowed ? self::sellableService($pdo, $input['serviceId']) : null;
            if ($service === null) {
                throw new PackagePurchaseException('SERVICE_NOT_ALLOWED');
            }

            $dateKey = LocalTime::localDateKey($input['startsAt']);
            $slots = (new Availability(new PdoWindowLoader($pdo)))->slotsForDay(new WindowRequest($service['id'], $dateKey, $dateKey), $now, $settings);
            if (!AppointmentWriter::offers($slots, $input['startsAt'])) {
                throw new PackagePurchaseException('SLOT_UNAVAILABLE');
            }

            $customer = Customers::find($pdo, $input['customerId']) ?? throw new PackagePurchaseException('PACKAGE_UNAVAILABLE');
            $appointmentId = AppointmentWriter::insertConfirmed($pdo, [
                'createdAt' => $now,
                ...self::serviceSnapshot($service),
                'customerId' => $customer->id,
                'startsAt' => $input['startsAt'],
                'firstName' => $customer->firstName,
                'lastName' => $customer->lastName,
                'email' => $customer->email,
                'phone' => $customer->phone,
                'comment' => $input['comment'],
            ]);
            Sql::run($pdo, 'INSERT INTO package_session (id, customerPackageId, appointmentId) VALUES (?, ?, ?)', [Id::generate(), $input['customerPackageId'], $appointmentId]);
            Milestones::sync($pdo, $input['customerPackageId']);

            $appointment = Appointment::find($pdo, $appointmentId) ?? throw new LogicException('Rendez-vous introuvable après écriture.');
            $activityId = AppointmentWriter::recordActivity($pdo, 'CREATED', $appointment);
            Audit::write($pdo, 'CUSTOMER', $customer->id, 'CUSTOMER_PACKAGE', $input['customerPackageId'], 'UPDATED', Row::string($sold, 'packageNameSnapshot'), after: [
                'appointmentId' => $appointmentId,
                ...Audit::appointmentValues($appointment->startsAt, $appointment->endsAt, $appointment->serviceName, $appointment->durationMinutes, $appointment->priceCents),
                'activityId' => $activityId,
            ]);

            return ['appointment' => $appointment, 'customer' => $customer];
        }));
    }

    /**
     * Un soin vendu en forfait doit être réservable, visible, en service et
     * dans un groupe actif.
     *
     * @return array{id: string, name: string, priceCents: int, durationMinutes: int, preparationMinutes: int, cleanupMinutes: int}|null
     */
    private static function sellableService(PDO $pdo, string $serviceId): ?array
    {
        $row = Sql::rows(
            $pdo,
            'SELECT s.id, s.name, s.priceCents, s.durationMinutes, s.preparationMinutes, s.cleanupMinutes
               FROM service s JOIN service_category c ON c.id = s.categoryId
              WHERE s.id = ? AND s.isBookable = 1 AND s.isVisible = 1 AND s.isArchived = 0 AND c.isActive = 1',
            [$serviceId],
        )[0] ?? null;

        return $row === null ? null : [
            'id' => Row::string($row, 'id'),
            'name' => Row::string($row, 'name'),
            'priceCents' => Row::int($row, 'priceCents'),
            'durationMinutes' => Row::int($row, 'durationMinutes'),
            'preparationMinutes' => Row::int($row, 'preparationMinutes'),
            'cleanupMinutes' => Row::int($row, 'cleanupMinutes'),
        ];
    }

    /**
     * @param array{id: string, name: string, priceCents: int, durationMinutes: int, preparationMinutes: int, cleanupMinutes: int} $service
     * @return array{serviceId: string, serviceName: string, priceCents: int, durationMinutes: int, preparationMinutes: int, cleanupMinutes: int}
     */
    private static function serviceSnapshot(array $service): array
    {
        return [
            'serviceId' => $service['id'],
            'serviceName' => $service['name'],
            'priceCents' => $service['priceCents'],
            'durationMinutes' => $service['durationMinutes'],
            'preparationMinutes' => $service['preparationMinutes'],
            'cleanupMinutes' => $service['cleanupMinutes'],
        ];
    }

    /**
     * Les refus des triggers de forfait se lisent comme un forfait indisponible ;
     * un chevauchement, comme un créneau pris entre-temps.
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
            if (DatabaseSignal::is($exception, 'customer_package_no_credit', 'customer_package_expired', 'customer_package_inactive')) {
                throw new PackagePurchaseException('PACKAGE_UNAVAILABLE');
            }
            if (DatabaseSignal::is($exception, 'appointment_overlap')) {
                throw new PackagePurchaseException('SLOT_UNAVAILABLE');
            }
            throw $exception;
        }
    }
}
