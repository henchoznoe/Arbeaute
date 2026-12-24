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
use Arbeaute\Reservation\Appointment;
use Arbeaute\Reservation\Visit;
use PDO;
use PDOException;

/**
 * Port de `lib/admin/appointment-status.ts`.
 *
 * `COMPLETED` n'est plus jamais écrit : un rendez-vous confirmé dont l'heure est
 * passée compte comme réalisé. Arzu ne fait que deux gestes : noter une absence,
 * ou rétablir un rendez-vous (absent ou annulé).
 */
final class AppointmentStatus
{
    public const string CONFIRMED = 'CONFIRMED';
    public const string NO_SHOW = 'NO_SHOW';

    /**
     * `$wholeVisit` note l'absence pour tous les soins confirmés de la visite ;
     * rétablir reste soin par soin.
     *
     * @return array{id: string, status: string, customerId: string|null}
     */
    public static function change(PDO $pdo, string $appointmentId, string $target, bool $wholeVisit = false): array
    {
        try {
            return Transaction::run($pdo, static function (PDO $pdo) use ($appointmentId, $target, $wholeVisit): array {
                BookingLock::acquire($pdo);
                $current = Sql::rows($pdo, 'SELECT id, status, customerId, startsAt, endsAt, allowsOverlap FROM appointment WHERE id = ? FOR UPDATE', [$appointmentId])[0] ?? null;
                if ($current === null) {
                    throw new AdminException(AdminException::NOT_FOUND);
                }
                $status = Row::string($current, 'status');
                $allowed = $target === self::CONFIRMED ? $status !== self::CONFIRMED : $status === self::CONFIRMED;
                if (!$allowed) {
                    throw new AdminException(AdminException::INVALID_TRANSITION);
                }

                // Un rendez-vous qu'Arzu a volontairement superposé garde son
                // droit : sans cette exception, le noter absent puis le rétablir
                // le bloquerait définitivement.
                if ($target === self::CONFIRMED && !Row::bool($current, 'allowsOverlap')) {
                    $conflict = Sql::int(
                        $pdo,
                        "SELECT COUNT(*) FROM appointment WHERE id <> ? AND status = 'CONFIRMED' AND startsAt < ? AND endsAt > ?",
                        [$appointmentId, Row::string($current, 'endsAt'), Row::string($current, 'startsAt')],
                    );
                    if ($conflict > 0) {
                        throw new AdminException(AdminException::OVERLAP);
                    }
                }

                $appointment = Appointment::find($pdo, $appointmentId) ?? throw new AdminException(AdminException::NOT_FOUND);
                $services = $wholeVisit && $target === self::NO_SHOW ? Visit::ownMembers($pdo, $appointment, forUpdate: true) : [$appointment];
                foreach ($services as $service) {
                    Sql::run(
                        $pdo,
                        $target === self::CONFIRMED
                            ? 'UPDATE appointment SET status = ?, cancelledAt = NULL WHERE id = ?'
                            : 'UPDATE appointment SET status = ? WHERE id = ?',
                        [$target, $service->id],
                    );
                    Sql::run($pdo, 'UPDATE package_session SET creditState = ? WHERE appointmentId = ?', [$target === self::NO_SHOW ? 'DECISION_REQUIRED' : 'COUNTED', $service->id]);
                    Milestones::syncForAppointment($pdo, $service->id);
                    Audit::write(
                        $pdo,
                        'ADMIN',
                        'admin',
                        'APPOINTMENT',
                        $service->id,
                        $target === self::CONFIRMED ? 'RESTORED' : 'UPDATED',
                        $service->serviceName,
                        ['status' => $status],
                        ['status' => $target],
                    );
                }

                return ['id' => $appointmentId, 'status' => $target, 'customerId' => Row::nullableString($current, 'customerId')];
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
     * Un prix convenu avec cette personne : rabais, geste, soin raccourci. Une
     * séance de forfait n'a pas de prix à elle.
     */
    public static function setPrice(PDO $pdo, string $appointmentId, int $priceCents): void
    {
        Transaction::run($pdo, static function (PDO $pdo) use ($appointmentId, $priceCents): void {
            $current = Sql::rows(
                $pdo,
                'SELECT a.servicePriceCents, a.serviceNameSnapshot, ps.id AS packageSessionId FROM appointment a LEFT JOIN package_session ps ON ps.appointmentId = a.id WHERE a.id = ? FOR UPDATE',
                [$appointmentId],
            )[0] ?? throw new AdminException(AdminException::NOT_FOUND);
            if (Row::nullableString($current, 'packageSessionId') !== null) {
                throw new AdminException(AdminException::PACKAGE_UNAVAILABLE);
            }
            $before = Row::int($current, 'servicePriceCents');
            if ($before === $priceCents) {
                return;
            }
            Sql::run($pdo, 'UPDATE appointment SET servicePriceCents = ? WHERE id = ?', [$priceCents, $appointmentId]);
            Audit::write($pdo, 'ADMIN', 'admin', 'APPOINTMENT', $appointmentId, 'UPDATED', Row::string($current, 'serviceNameSnapshot'), ['priceCents' => $before], ['priceCents' => $priceCents]);
        });
    }

    /**
     * Note ou retire un bon Realdeals. Sans effet sur une séance de forfait, ni
     * quand rien ne change.
     */
    public static function setRealdeals(PDO $pdo, string $appointmentId, bool $hasRealdeals): void
    {
        Transaction::run($pdo, static function (PDO $pdo) use ($appointmentId, $hasRealdeals): void {
            $current = Sql::rows(
                $pdo,
                'SELECT a.hasRealdeals, a.serviceNameSnapshot, ps.id AS packageSessionId FROM appointment a LEFT JOIN package_session ps ON ps.appointmentId = a.id WHERE a.id = ? FOR UPDATE',
                [$appointmentId],
            )[0] ?? null;
            if ($current === null) {
                throw new AdminException(AdminException::NOT_FOUND);
            }
            if (Row::nullableString($current, 'packageSessionId') !== null || Row::bool($current, 'hasRealdeals') === $hasRealdeals) {
                return;
            }
            Sql::run($pdo, 'UPDATE appointment SET hasRealdeals = ?, realdealsValidUntil = NULL WHERE id = ?', [$hasRealdeals ? 1 : 0, $appointmentId]);
            Audit::write(
                $pdo,
                'ADMIN',
                'admin',
                'APPOINTMENT',
                $appointmentId,
                'UPDATED',
                Row::string($current, 'serviceNameSnapshot'),
                ['hasRealdeals' => Row::bool($current, 'hasRealdeals')],
                ['hasRealdeals' => $hasRealdeals],
            );
        });
    }
}
