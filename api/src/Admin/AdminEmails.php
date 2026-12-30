<?php

declare(strict_types=1);

namespace Arbeaute\Admin;

use Arbeaute\Audit\Audit;
use Arbeaute\Config;
use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use Arbeaute\Database\Transaction;
use Arbeaute\Mail\Mailer;
use Arbeaute\Mail\Outbox;
use Arbeaute\Notifications\MailNotifier;
use Arbeaute\Reservation\Appointment;
use Arbeaute\Reservation\Customers;
use Arbeaute\Reservation\LocalTime;
use Arbeaute\Reservation\Visit;
use Arbeaute\Support\Clock;
use Arbeaute\Support\French;
use PDO;

/**
 * Port de `lib/admin/emails.ts` et `lib/actions/admin-emails.ts` : les
 * e-mails envoyés, le débit d'envoi du jour, et le renvoi d'un échec.
 */
final class AdminEmails
{
    public const int PAGE_SIZE = 25;

    /**
     * Seuls les messages déclenchés par une réservation se reconstruisent à
     * partir du rendez-vous ; un rappel ou une demande renvoyés plus tard
     * pourraient annoncer une heure passée ou un contenu qui ne correspond plus.
     */
    public const array RESENDABLE_KINDS = ['BOOKING_CONFIRMATION', 'BOOKING_RESCHEDULED', 'BOOKING_CANCELLED'];

    /** Les messages reçus par l'institut, jamais rattachés à un client. */
    public const string INSTITUTE_KINDS = "'LATE_REQUEST_SUBMITTED', 'DAILY_DIGEST', 'WEEKLY_DIGEST'";

    private const string NOT_RESENT = 'NOT EXISTS (SELECT 1 FROM email_delivery n WHERE n.resendOfId = d.id)';

    /** Un échec renvoyé n'attend plus rien : c'est son renvoi qui compte. */
    private const string FAILED = "d.status = 'FAILED' AND " . self::NOT_RESENT;

    private const array FILTERS = [
        'all' => '1 = 1',
        'failed' => self::FAILED,
        'waiting' => "d.status = 'PENDING'",
        'confirmations' => "d.kind = 'BOOKING_CONFIRMATION'",
        'changes' => "d.kind IN ('BOOKING_RESCHEDULED', 'BOOKING_CANCELLED', 'DAY_MESSAGE')",
        'reminders' => "d.kind IN ('APPOINTMENT_REMINDER', 'EVE_REMINDER', 'REVIEW_REQUEST')",
        'requests' => "d.kind IN ('LATE_REQUEST_RECEIVED', 'LATE_REQUEST_DECLINED', 'LATE_REQUEST_EXPIRED')",
        'institute' => 'd.kind IN (' . self::INSTITUTE_KINDS . ')',
    ];

    /** @return array<string, mixed> */
    public static function overview(PDO $pdo, Config $config, Clock $clock, string $filter, string $query, ?string $customerId, int $page): array
    {
        $usage = Outbox::usage($pdo, $clock->now());
        $customer = $customerId === null ? null : Sql::rows($pdo, 'SELECT id, firstName, lastName FROM customer WHERE id = ? AND anonymizedAt IS NULL', [$customerId])[0] ?? null;
        $filter = array_key_exists($filter, self::FILTERS) ? $filter : 'all';

        return [
            ...self::page($pdo, $filter, $query, $customerId, $page),
            'filter' => $filter,
            'q' => $query,
            'customer' => $customer === null ? null : ['id' => Row::string($customer, 'id'), 'name' => self::name($customer)],
            'failedCount' => Sql::int($pdo, 'SELECT COUNT(*) FROM email_delivery d WHERE ' . self::FAILED),
            'usage' => ['sentToday' => $usage['sentToday'], 'waiting' => $usage['waiting'], 'dailyLimit' => $config->mailDailyLimit, 'perMinute' => $config->mailPerMinute],
            'emailsEnabled' => $config->emailsEnabled(),
        ];
    }

    /** @return array{deliveries: list<array<string, mixed>>, page: int, totalPages: int, totalCount: int} */
    private static function page(PDO $pdo, string $filter, string $query, ?string $customerId, int $requestedPage): array
    {
        $where = self::FILTERS[$filter];
        $parameters = [];
        if ($customerId !== null) {
            $where .= ' AND d.customerId = ?';
            $parameters[] = $customerId;
        }
        if ($query !== '') {
            $where .= ' AND (d.recipient LIKE ? OR c.searchName LIKE ?)';
            $parameters[] = '%' . AdminCustomers::like($query) . '%';
            $parameters[] = '%' . AdminCustomers::like(Customers::searchName(null, $query)) . '%';
        }
        $totalCount = Sql::int($pdo, 'SELECT COUNT(*) FROM email_delivery d LEFT JOIN customer c ON c.id = d.customerId WHERE ' . $where, $parameters);
        $totalPages = max(1, (int) ceil($totalCount / self::PAGE_SIZE));
        $page = min(max(1, $requestedPage), $totalPages);

        return [
            'deliveries' => self::select($pdo, $where, $parameters, self::PAGE_SIZE, ($page - 1) * self::PAGE_SIZE),
            'page' => $page,
            'totalPages' => $totalPages,
            'totalCount' => $totalCount,
        ];
    }

    /**
     * Les derniers e-mails d'une personne, pour sa fiche ; sans les codes de
     * connexion, qui chasseraient les autres.
     *
     * @return list<array<string, mixed>>
     */
    public static function forCustomer(PDO $pdo, string $customerId): array
    {
        return self::select($pdo, "d.customerId = ? AND d.kind <> 'LOGIN_CODE'", [$customerId], 5);
    }

    /**
     * Pour un rendez-vous : aussi les envois des autres soins de sa visite, et
     * la confirmation commune aux dates réservées avec lui, tant qu'elles sont
     * au même client.
     *
     * @return list<array<string, mixed>>
     */
    public static function forAppointment(PDO $pdo, string $appointmentId): array
    {
        return self::select($pdo, "d.appointmentId = ?
            OR d.appointmentId IN (SELECT m.id FROM appointment t JOIN appointment m ON m.visitId = t.visitId WHERE t.id = ?)
            OR (d.kind = 'BOOKING_CONFIRMATION' AND d.appointmentId IN (
                SELECT m.id FROM appointment t JOIN appointment m ON m.bookingId = t.bookingId AND m.customerId = t.customerId WHERE t.id = ?))",
            [$appointmentId, $appointmentId, $appointmentId], 5);
    }

    /**
     * @param list<string> $parameters
     * @return list<array<string, mixed>>
     */
    private static function select(PDO $pdo, string $where, array $parameters, int $limit, int $offset = 0): array
    {
        $iso = static fn (?string $value): ?string => $value === null ? null : LocalTime::toIso(LocalTime::fromDatabase($value));

        return array_map(static function (array $row) use ($iso): array {
            $service = Row::nullableString($row, 'serviceNameSnapshot');

            return [
                'id' => Row::string($row, 'id'),
                'kind' => Row::string($row, 'kind'),
                'status' => Row::string($row, 'status'),
                'recipient' => Row::string($row, 'recipient'),
                'subject' => Row::string($row, 'subject'),
                'error' => Row::nullableString($row, 'error'),
                'attempts' => Row::int($row, 'attempts'),
                'appointmentId' => Row::nullableString($row, 'appointmentId'),
                'serviceLabel' => $service === null ? null : French::serviceLabel($service, Row::nullableString($row, 'categoryName')),
                'customer' => Row::nullableString($row, 'knownCustomerId') === null ? null : ['id' => Row::string($row, 'knownCustomerId'), 'name' => self::name($row)],
                'forInstitute' => Row::bool($row, 'forInstitute'),
                'resent' => Row::bool($row, 'resent'),
                'sentAt' => $iso(Row::nullableString($row, 'sentAt')),
                'createdAt' => $iso(Row::string($row, 'createdAt')),
            ];
        }, Sql::rows(
            $pdo,
            'SELECT d.id, d.kind, d.status, d.recipient, d.subject, d.error, d.attempts, d.appointmentId, d.sentAt, d.createdAt,
                    a.serviceNameSnapshot, sc.name AS categoryName,
                    IF(c.anonymizedAt IS NULL, c.id, NULL) AS knownCustomerId, c.firstName, c.lastName,
                    d.kind IN (' . self::INSTITUTE_KINDS . ') AS forInstitute, NOT ' . self::NOT_RESENT . ' AS resent
               FROM email_delivery d
               LEFT JOIN customer c ON c.id = d.customerId
               LEFT JOIN appointment a ON a.id = d.appointmentId
               LEFT JOIN service s ON s.id = a.serviceId
               LEFT JOIN service_category sc ON sc.id = s.categoryId
              WHERE ' . $where . " ORDER BY d.createdAt DESC, d.id DESC LIMIT {$limit} OFFSET {$offset}",
            $parameters,
        ));
    }

    /** @param array<string, mixed> $row */
    private static function name(array $row): string
    {
        return trim(Row::nullableString($row, 'firstName') . ' ' . Row::string($row, 'lastName'));
    }

    /**
     * Reconstruit le message depuis le rendez-vous (rien d'autre que l'objet et
     * le destinataire n'est gardé), le met en file et tente l'envoi aussitôt.
     *
     * @return array{ok: bool, message: string}
     */
    public static function resend(PDO $pdo, string $deliveryId, Config $config, Clock $clock, Mailer $mailer): array
    {
        // L'échec reste verrouillé jusqu'à la mise en file : un double clic ne
        // renvoie qu'une fois. Le SMTP, lui, attend la fin de la transaction.
        $queued = Transaction::run($pdo, static function (PDO $pdo) use ($deliveryId, $config, $clock): array {
            $refuse = static fn (string $message): array => ['id' => null, 'message' => $message];
            $delivery = Sql::rows($pdo, 'SELECT kind, status, appointmentId FROM email_delivery WHERE id = ? FOR UPDATE', [$deliveryId])[0] ?? null;
            if ($delivery === null) {
                return $refuse('Cet envoi n’est plus dans la liste. Rafraîchissez la page.');
            }
            $status = Row::string($delivery, 'status');
            if ($status === 'SENT') {
                return $refuse('Cet e-mail est déjà parti.');
            }
            if ($status !== 'FAILED') {
                return $refuse('Ce message n’est plus à renvoyer.');
            }
            if (Sql::int($pdo, 'SELECT COUNT(*) FROM email_delivery WHERE resendOfId = ?', [$deliveryId]) > 0) {
                return $refuse('Cet e-mail a déjà été renvoyé.');
            }
            $kind = Row::string($delivery, 'kind');
            $appointmentId = Row::nullableString($delivery, 'appointmentId');
            if (!in_array($kind, self::RESENDABLE_KINDS, true) || $appointmentId === null) {
                return $refuse('Ce message ne peut plus être reconstruit. Seules les confirmations, les déplacements et les annulations peuvent repartir.');
            }
            if (!$config->emailsEnabled()) {
                return $refuse('L’envoi d’e-mails n’est pas configuré sur ce site. Vérifiez les réglages SMTP.');
            }
            $appointment = Appointment::find($pdo, $appointmentId);
            if ($appointment === null || $appointment->customerEmail === null) {
                return $refuse('Le rendez-vous n’a plus d’adresse e-mail. Ajoutez-en une sur son client, puis réessayez.');
            }
            $built = self::rebuild($pdo, new MailNotifier(static fn (): PDO => $pdo, $config, $clock), $appointment, $kind);
            $id = Outbox::queue($pdo, $kind, $appointment->customerEmail, $built['mail'], $appointment->id, $built['attachments'], customerId: $appointment->customerId, resendOfId: $deliveryId);
            Audit::write($pdo, 'ADMIN', 'admin', 'APPOINTMENT', $appointment->id, 'EMAIL_RESENT', $appointment->serviceName, after: ['startsAt' => LocalTime::toIso($appointment->startsAt), 'emailKind' => $kind]);

            return ['id' => $id, 'message' => ''];
        });
        if ($queued['id'] === null) {
            return ['ok' => false, 'message' => $queued['message']];
        }
        Outbox::drain($pdo, $mailer, $config, $clock->now(), 5);
        $status = Sql::rows($pdo, 'SELECT status FROM email_delivery WHERE id = ?', [$queued['id']])[0]['status'] ?? null;

        return match ($status) {
            'SENT' => ['ok' => true, 'message' => 'L’e-mail est reparti.'],
            'PENDING' => ['ok' => true, 'message' => 'L’e-mail attend son tour : il partira dans quelques minutes.'],
            default => ['ok' => false, 'message' => 'L’envoi a de nouveau échoué. Réessayez plus tard ; le détail est dans la liste ci-dessous.'],
        };
    }

    /**
     * Le message entier, tel qu'il se lit aujourd'hui : toutes les dates encore
     * confirmées pour une confirmation, la visite pour le reste. S'il n'en
     * reste rien, le rendez-vous seul.
     *
     * @return array{mail: array{subject: string, text: string, html: string}, attachments: list<array{filename: string, contentType: string, content: string}>}
     */
    private static function rebuild(PDO $pdo, MailNotifier $notifier, Appointment $appointment, string $kind): array
    {
        if ($kind === 'BOOKING_CANCELLED') {
            // Les soins annulés au même instant que celui-ci.
            $cancelled = $appointment->visitId === null ? [] : self::appointments(
                $pdo,
                "a.visitId = ? AND a.status = 'CANCELLED' AND a.cancelledAt = (SELECT cancelledAt FROM appointment WHERE id = ?)",
                [$appointment->visitId, $appointment->id],
            );

            return $cancelled === []
                ? $notifier->buildForAppointment($appointment, $kind)
                : $notifier->buildCancelled($cancelled, Visit::members($pdo, $appointment));
        }
        if ($kind === 'BOOKING_RESCHEDULED') {
            return $notifier->buildRescheduled(Visit::members($pdo, $appointment) ?: [$appointment]);
        }
        $visits = [];
        if ($appointment->bookingId === null) {
            $visits[] = Visit::members($pdo, $appointment) ?: [$appointment];
        } else {
            // Une date passée depuis à un autre client ne part pas à celui-ci.
            foreach (self::appointments($pdo, "a.bookingId = ? AND a.customerId <=> ? AND a.status = 'CONFIRMED'", [$appointment->bookingId, $appointment->customerId]) as $member) {
                $visits[$member->visitId ?? $member->id][] = $member;
            }
        }

        return $notifier->buildBooking(array_values($visits) ?: [[$appointment]]);
    }

    /**
     * @param list<?string> $parameters
     * @return list<Appointment>
     */
    private static function appointments(PDO $pdo, string $where, array $parameters): array
    {
        return array_map(Appointment::fromRow(...), Sql::rows(
            $pdo,
            "SELECT a.*, c.name AS categoryName FROM appointment a
               JOIN service s ON s.id = a.serviceId
               LEFT JOIN service_category c ON c.id = s.categoryId
              WHERE {$where} ORDER BY a.startsAt",
            $parameters,
        ));
    }
}
