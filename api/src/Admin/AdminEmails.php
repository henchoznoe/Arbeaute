<?php

declare(strict_types=1);

namespace Arbeaute\Admin;

use Arbeaute\Config;
use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use Arbeaute\Mail\Mailer;
use Arbeaute\Mail\Outbox;
use Arbeaute\Notifications\MailNotifier;
use Arbeaute\Reservation\Appointment;
use Arbeaute\Reservation\LocalTime;
use Arbeaute\Reservation\Visit;
use Arbeaute\Support\Clock;
use PDO;

/**
 * Port de `lib/admin/emails.ts` et `lib/actions/admin-emails.ts` : les
 * derniers e-mails, le débit d'envoi du jour, et le renvoi d'un échec.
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

    /** @return array<string, mixed> */
    public static function overview(PDO $pdo, Config $config, Clock $clock): array
    {
        $usage = Outbox::usage($pdo, $clock->now());

        return [
            'deliveries' => self::deliveries($pdo, null, self::PAGE_SIZE),
            'failedCount' => Sql::int($pdo, "SELECT COUNT(*) FROM email_delivery WHERE status = 'FAILED'"),
            'usage' => ['sentToday' => $usage['sentToday'], 'waiting' => $usage['waiting'], 'dailyLimit' => $config->mailDailyLimit, 'perMinute' => $config->mailPerMinute],
            'emailsEnabled' => $config->emailsEnabled(),
        ];
    }

    /**
     * Pour un rendez-vous : aussi les envois des autres soins de sa visite, et
     * la confirmation commune aux dates réservées avec lui, tant qu'elles sont
     * au même client.
     *
     * @return list<array<string, mixed>>
     */
    public static function deliveries(PDO $pdo, ?string $appointmentId, int $limit): array
    {
        return array_map(static fn (array $row): array => [
            'id' => Row::string($row, 'id'),
            'kind' => Row::string($row, 'kind'),
            'status' => Row::string($row, 'status'),
            'recipient' => Row::string($row, 'recipient'),
            'error' => Row::nullableString($row, 'error'),
            'attempts' => Row::int($row, 'attempts'),
            'appointmentId' => Row::nullableString($row, 'appointmentId'),
            'createdAt' => LocalTime::toIso(LocalTime::fromDatabase(Row::string($row, 'createdAt'))),
        ], Sql::rows(
            $pdo,
            'SELECT id, kind, status, recipient, error, attempts, appointmentId, createdAt FROM email_delivery'
            . ($appointmentId === null ? '' : " WHERE appointmentId = ?
                OR appointmentId IN (SELECT m.id FROM appointment t JOIN appointment m ON m.visitId = t.visitId WHERE t.id = ?)
                OR (kind = 'BOOKING_CONFIRMATION' AND appointmentId IN (
                    SELECT m.id FROM appointment t JOIN appointment m ON m.bookingId = t.bookingId AND m.customerId = t.customerId WHERE t.id = ?))")
            . ' ORDER BY createdAt DESC, id DESC LIMIT ' . $limit,
            $appointmentId === null ? [] : [$appointmentId, $appointmentId, $appointmentId],
        ));
    }

    /**
     * Reconstruit le message depuis le rendez-vous (rien d'autre que l'objet et
     * le destinataire n'est gardé), le met en file et tente l'envoi aussitôt.
     *
     * @return array{ok: bool, message: string}
     */
    public static function resend(PDO $pdo, string $deliveryId, Config $config, Clock $clock, Mailer $mailer): array
    {
        $delivery = Sql::rows($pdo, 'SELECT kind, status, appointmentId FROM email_delivery WHERE id = ?', [$deliveryId])[0] ?? null;
        if ($delivery === null) {
            return ['ok' => false, 'message' => 'Cet envoi n’est plus dans la liste. Rafraîchissez la page.'];
        }
        if (Row::string($delivery, 'status') === 'SENT') {
            return ['ok' => false, 'message' => 'Cet e-mail est déjà parti.'];
        }
        $kind = Row::string($delivery, 'kind');
        $appointmentId = Row::nullableString($delivery, 'appointmentId');
        if (!in_array($kind, self::RESENDABLE_KINDS, true) || $appointmentId === null) {
            return ['ok' => false, 'message' => 'Ce message ne peut plus être reconstruit. Seules les confirmations, les déplacements et les annulations peuvent repartir.'];
        }
        if (!$config->emailsEnabled()) {
            return ['ok' => false, 'message' => 'L’envoi d’e-mails n’est pas configuré sur ce site. Vérifiez les réglages SMTP.'];
        }
        $appointment = Appointment::find($pdo, $appointmentId);
        if ($appointment === null || $appointment->customerEmail === null) {
            return ['ok' => false, 'message' => 'Le rendez-vous n’a plus d’adresse e-mail. Ajoutez-en une sur son client, puis réessayez.'];
        }
        $built = self::rebuild($pdo, new MailNotifier(static fn (): PDO => $pdo, $config, $clock), $appointment, $kind);
        $id = Outbox::queue($pdo, $kind, $appointment->customerEmail, $built['mail'], $appointment->id, $built['attachments']);
        Outbox::drain($pdo, $mailer, $config, $clock->now(), 5);
        $status = Sql::rows($pdo, 'SELECT status FROM email_delivery WHERE id = ?', [$id])[0]['status'] ?? null;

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
