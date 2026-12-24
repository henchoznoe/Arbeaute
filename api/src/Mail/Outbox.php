<?php

declare(strict_types=1);

namespace Arbeaute\Mail;

use Arbeaute\Config;
use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use Arbeaute\Database\Transaction;
use Arbeaute\Reservation\LocalTime;
use Arbeaute\Reservation\Visit;
use Arbeaute\Security\LoginCodes;
use Arbeaute\Support\Id;
use DateTimeImmutable;
use PDO;
use Throwable;

/**
 * La file d'envoi, dans `email_delivery`. Port de `lib/email/send.ts`, avec une
 * différence : Resend acceptait tout de suite, le SMTP de Hostinger plafonne
 * le débit (par minute et par jour). Un message qui dépasse attend son tour
 * au lieu d'échouer, et une erreur passagère est retentée deux fois.
 *
 * Un envoi ne bloque jamais une réservation : la file est remplie après la
 * transaction, et vidée après la réponse (`index.php`) ou par le cron.
 */
final class Outbox
{
    public const int MAX_ATTEMPTS = 3;
    /** Délai avant de retenter un échec, ou de reprendre un envoi interrompu. */
    public const int RETRY_MINUTES = 15;

    /**
     * Met un message en file ; rend son identifiant, ou `null` si la clé de
     * déduplication existe déjà (rappel ou bilan déjà préparé).
     * `$customerId` reste vide pour un message destiné à l'institut.
     *
     * @param array{subject: string, text: string, html: string} $mail
     * @param list<array{filename: string, contentType: string, content: string}> $attachments
     */
    public static function queue(
        PDO $pdo,
        string $kind,
        string $to,
        array $mail,
        ?string $appointmentId = null,
        array $attachments = [],
        ?DateTimeImmutable $appointmentStartsAt = null,
        ?string $deduplicationKey = null,
        ?string $visitSignature = null,
        ?string $customerId = null,
        ?string $resendOfId = null,
    ): ?string {
        $id = Id::generate();
        $payload = json_encode([
            'text' => $mail['text'],
            'html' => $mail['html'],
            'attachments' => array_map(static fn (array $attachment): array => [...$attachment, 'content' => base64_encode($attachment['content'])], $attachments),
            ...($visitSignature === null ? [] : ['visitSignature' => $visitSignature]),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $inserted = Sql::run(
            $pdo,
            'INSERT IGNORE INTO email_delivery (id, kind, status, recipient, subject, appointmentId, appointmentStartsAt, deduplicationKey, attempts, payload, customerId, resendOfId)
             VALUES (?, ?, \'PENDING\', ?, ?, ?, ?, ?, 0, ?, ?, ?)',
            [$id, $kind, $to, mb_substr($mail['subject'], 0, 998), $appointmentId, $appointmentStartsAt === null ? null : LocalTime::toDatabase($appointmentStartsAt), $deduplicationKey, $payload, $customerId, $resendOfId],
        )->rowCount();

        return $inserted === 1 ? $id : null;
    }

    /** @return array{sentToday: int, sentLastMinute: int, waiting: int} */
    public static function usage(PDO $pdo, DateTimeImmutable $now): array
    {
        $dayStart = LocalTime::localDayBounds(LocalTime::localDateKey($now))['start'];
        $row = Sql::rows(
            $pdo,
            "SELECT
               (SELECT COUNT(*) FROM email_delivery WHERE status = 'SENT' AND sentAt >= ?) AS sentToday,
               (SELECT COUNT(*) FROM email_delivery WHERE status = 'SENT' AND sentAt > ?) AS sentLastMinute,
               (SELECT COUNT(*) FROM email_delivery WHERE status = 'PENDING' AND payload IS NOT NULL) AS waiting",
            [LocalTime::toDatabase($dayStart), LocalTime::toDatabase($now->modify('-60 seconds'))],
        )[0] ?? [];

        return ['sentToday' => Row::int($row, 'sentToday'), 'sentLastMinute' => Row::int($row, 'sentLastMinute'), 'waiting' => Row::int($row, 'waiting')];
    }

    /**
     * Envoie ce qui attend, codes de connexion d'abord, puis dans l'ordre d'arrivée et sans dépasser les
     * plafonds. Deux processus peuvent tourner à la fois (fin de requête et
     * cron) : chaque message est réclamé par une écriture conditionnelle.
     *
     * @return array{sent: int, failed: int, deferred: int}
     */
    public static function drain(PDO $pdo, Mailer $mailer, Config $config, DateTimeImmutable $now, int $limit = 20): array
    {
        $report = ['sent' => 0, 'failed' => 0, 'deferred' => 0];
        $retryBefore = LocalTime::toDatabase($now->modify('-' . self::RETRY_MINUTES . ' minutes'));
        // Quelqu'un attendait ce code devant son écran : périmé, il ne sert plus.
        Sql::run(
            $pdo,
            "UPDATE email_delivery SET status = 'SKIPPED', payload = NULL, updatedAt = ? WHERE kind = 'LOGIN_CODE' AND status = 'PENDING' AND createdAt < ?",
            [LocalTime::toDatabase($now), LocalTime::toDatabase($now->modify('-' . LoginCodes::VALID_MINUTES . ' minutes'))],
        );
        // Interrompu pendant son dernier essai : plus personne ne le reprendrait.
        $abandoned = Sql::run(
            $pdo,
            "UPDATE email_delivery SET status = 'FAILED', error = 'Envoi interrompu pendant le dernier essai.', payload = NULL, updatedAt = ?
              WHERE status = 'PENDING' AND payload IS NOT NULL AND attempts >= ? AND updatedAt < ?",
            [LocalTime::toDatabase($now), self::MAX_ATTEMPTS, $retryBefore],
        )->rowCount();
        $rows = Sql::rows(
            $pdo,
            "SELECT id, kind, recipient, subject, appointmentId, appointmentStartsAt, deduplicationKey, attempts, payload FROM email_delivery
              WHERE status = 'PENDING' AND payload IS NOT NULL AND attempts < ? AND (attempts = 0 OR updatedAt < ?)
              ORDER BY kind = 'LOGIN_CODE' DESC, createdAt, id LIMIT " . max(1, $limit),
            [self::MAX_ATTEMPTS, $retryBefore],
        );
        foreach ($rows as $row) {
            $usage = self::usage($pdo, $now);
            if ($usage['sentToday'] >= $config->mailDailyLimit || $usage['sentLastMinute'] >= $config->mailPerMinute) {
                $report['deferred'] += count($rows) - $report['sent'] - $report['failed'];
                break;
            }
            $id = Row::string($row, 'id');
            $attempts = Row::int($row, 'attempts');
            if (in_array(Row::string($row, 'kind'), ['APPOINTMENT_REMINDER', 'EVE_REMINDER'], true)) {
                $key = explode('/', Row::nullableString($row, 'deduplicationKey') ?? '');
                $visitId = ($key[1] ?? '') === 'visit' ? $key[2] ?? null : null;
                $startsAt = Row::nullableString($row, 'appointmentStartsAt');
                // « À demain » ne part que la veille.
                $valid = (Row::string($row, 'kind') !== 'EVE_REMINDER' || ($startsAt !== null && ScheduledMail::isTomorrow(LocalTime::fromDatabase($startsAt), $now)))
                    && ($visitId === null ? self::reminderStillValid($pdo, $row, $now) : self::visitReminderStillValid($pdo, $row, $visitId, $now));
                if (!$valid) {
                    // Écarter et refaire vont ensemble : une panne entre les deux perdrait le rappel.
                    try {
                        Transaction::run($pdo, static function (PDO $pdo) use ($startsAt, $id, $attempts, $visitId, $config, $now): void {
                            // Annulé, déplacé ou déjà passé : un rappel faux est pire que pas de rappel.
                            // La clé est libérée, sinon le rappel refait à la même heure serait refusé.
                            $skipped = Sql::run($pdo, "UPDATE email_delivery SET status = 'SKIPPED', payload = NULL, deduplicationKey = NULL, updatedAt = ? WHERE id = ? AND status = 'PENDING' AND attempts = ?", [LocalTime::toDatabase($now), $id, $attempts])->rowCount();
                            // Une visite qui a changé est refaite ; seul celui qui a écarté la remet en file.
                            if ($skipped === 1 && $visitId !== null) {
                                ScheduledMail::queueVisitReminder($pdo, $config, $visitId, $now, $startsAt === null ? null : LocalTime::fromDatabase($startsAt));
                            }
                        });
                    } catch (Throwable $exception) {
                        // Le rappel reste en file ; il ne doit pas retenir les confirmations.
                        error_log('reminder.requeue_failed: ' . $exception::class);
                        $report['failed']++;
                    }
                    continue;
                }
            }
            $claimed = Sql::run($pdo, "UPDATE email_delivery SET attempts = attempts + 1, updatedAt = ? WHERE id = ? AND status = 'PENDING' AND attempts = ?", [LocalTime::toDatabase($now), $id, $attempts])->rowCount();
            if ($claimed !== 1) {
                continue;
            }
            $payload = json_decode(Row::string($row, 'payload'), true);
            try {
                if (!is_array($payload) || !is_string($payload['text'] ?? null) || !is_string($payload['html'] ?? null)) {
                    throw new \RuntimeException('Message illisible dans la file.');
                }
                $attachments = array_values(array_map(static fn (mixed $attachment): array => [
                    'filename' => is_array($attachment) && is_string($attachment['filename'] ?? null) ? $attachment['filename'] : 'piece-jointe',
                    'contentType' => is_array($attachment) && is_string($attachment['contentType'] ?? null) ? $attachment['contentType'] : 'application/octet-stream',
                    'content' => is_array($attachment) && is_string($attachment['content'] ?? null) ? (string) base64_decode($attachment['content'], true) : '',
                ], is_array($payload['attachments'] ?? null) ? $payload['attachments'] : []));
                $providerId = $mailer->send(Row::string($row, 'recipient'), Row::string($row, 'subject'), $payload['text'], $payload['html'], $attachments);
                Sql::run($pdo, "UPDATE email_delivery SET status = 'SENT', sentAt = ?, providerId = ?, error = NULL, payload = NULL, updatedAt = ? WHERE id = ?", [LocalTime::toDatabase($now), mb_substr($providerId, 0, 191), LocalTime::toDatabase($now), $id]);
                $report['sent']++;
            } catch (Throwable $exception) {
                $final = $attempts + 1 >= self::MAX_ATTEMPTS;
                // Abandonné : le corps n'est pas gardé ; un renvoi le reconstruit
                // depuis le rendez-vous (`Admin\AdminEmails::resend`). Écarté entre-temps :
                // des coordonnées viennent d'être effacées, l'erreur citerait l'adresse.
                Sql::run(
                    $pdo,
                    'UPDATE email_delivery SET status = ?, error = ?, updatedAt = ?' . ($final ? ', payload = NULL' : '') . " WHERE id = ? AND status = 'PENDING'",
                    [$final ? 'FAILED' : 'PENDING', mb_substr($exception->getMessage(), 0, 2000), LocalTime::toDatabase($now), $id],
                );
                $report['failed']++;
            }
        }

        return [...$report, 'failed' => $report['failed'] + $abandoned];
    }

    /** @param array<string, mixed> $row */
    private static function visitReminderStillValid(PDO $pdo, array $row, string $visitId, DateTimeImmutable $now): bool
    {
        $payload = json_decode(Row::string($row, 'payload'), true);
        $members = Visit::membersOf($pdo, $visitId);

        return $members !== [] && $members[0]->startsAt > $now
            && is_array($payload) && ($payload['visitSignature'] ?? null) === ScheduledMail::visitSignature($members);
    }

    /** @param array<string, mixed> $row */
    private static function reminderStillValid(PDO $pdo, array $row, DateTimeImmutable $now): bool
    {
        $startsAt = Row::nullableString($row, 'appointmentStartsAt');
        $appointment = Sql::rows($pdo, 'SELECT status, startsAt FROM appointment WHERE id = ?', [Row::nullableString($row, 'appointmentId') ?? ''])[0] ?? null;

        return $startsAt !== null && $appointment !== null
            && Row::string($appointment, 'status') === 'CONFIRMED'
            && LocalTime::fromDatabase(Row::string($appointment, 'startsAt')) == LocalTime::fromDatabase($startsAt)
            && LocalTime::fromDatabase($startsAt) > $now;
    }
}
