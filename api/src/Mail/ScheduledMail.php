<?php

declare(strict_types=1);

namespace Arbeaute\Mail;

use Arbeaute\Config;
use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use Arbeaute\Notifications\MailNotifier;
use Arbeaute\Packages\PackageRules;
use Arbeaute\Reservation\Appointment;
use Arbeaute\Reservation\LocalTime;
use Arbeaute\Reservation\Visit;
use Arbeaute\Support\French;
use DateTimeImmutable;
use PDO;

/**
 * Port de `lib/email/reminder-run.ts`, `weekly-run.ts` et `weekly-summary.ts` :
 * les deux messages planifiés. Ils sont mis en file avec une clé de
 * déduplication, si bien qu'un cron lancé deux fois ne double rien.
 *
 * Les crons de hPanel suivent l'heure du serveur, et non celle de Bulle : les
 * deux tâches raisonnent en dates locales et ne dépendent d'aucune heure
 * exacte de déclenchement.
 */
final class ScheduledMail
{
    private const int REMINDER_WORKING_DAYS = 2;
    /** Un rendez-vous dans moins de deux heures ne reçoit plus de rappel. */
    private const int MINIMUM_REMINDER_LEAD_HOURS = 2;

    /**
     * Rappels deux jours ouvrables à l'avance : lundi → jeudi, mardi → vendredi.
     * Le client garde ainsi près d'une journée avant la limite pour annuler. Un
     * échec est rattrapé aux passages suivants ; un rendez-vous pris depuis
     * moins de 24 heures attend, sa confirmation vient de partir. La veille part
     * un second rappel, plus court ; il remplace le premier s'il n'est pas parti.
     *
     * @return array{queued: int, skipped: int, withoutEmail: int}
     */
    public static function queueReminders(PDO $pdo, Config $config, DateTimeImmutable $now): array
    {
        $report = ['queued' => 0, 'skipped' => 0, 'withoutEmail' => 0];
        if (!$config->emailsEnabled()) {
            return $report;
        }
        [$minimum, $end] = self::reminderWindow($now);
        $rows = Sql::rows(
            $pdo,
            "SELECT a.*, c.name AS categoryName FROM appointment a JOIN service s ON s.id = a.serviceId LEFT JOIN service_category c ON c.id = s.categoryId LEFT JOIN customer p ON p.id = a.customerId
              WHERE a.status = 'CONFIRMED' AND COALESCE(p.remindersEnabled, 1) = 1 AND a.startsAt >= ? AND a.startsAt < ? AND a.createdAt <= ? ORDER BY a.startsAt",
            [LocalTime::toDatabase($minimum), LocalTime::toDatabase($end), LocalTime::toDatabase($now->modify('-24 hours'))],
        );
        $seen = [];
        foreach ($rows as $row) {
            $appointment = Appointment::fromRow($row);
            if ($appointment->visitId !== null) {
                if (isset($seen[$appointment->visitId])) {
                    continue;
                }
                $seen[$appointment->visitId] = true;
            }
            $members = Visit::members($pdo, $appointment);
            // L'arrivée décide pour toute la visite : pas de rappel pour la seule suite.
            if ($members === [] || !self::isDue($members[0]->startsAt, $now)) {
                continue;
            }
            if ($members[0]->customerEmail === null) {
                $report['withoutEmail']++;
                continue;
            }
            $report[self::queueReminder($pdo, $config, $members, $now) ? 'queued' : 'skipped']++;
        }

        return $report;
    }

    /**
     * « Votre avis », le lendemain d'une visite et une seule fois par personne.
     * Deux jours de rattrapage si le cron a manqué ; une absence notée entre-temps
     * ne reçoit rien, pas plus que qui ne veut pas de rappels.
     */
    public static function queueReviewRequests(PDO $pdo, Config $config, DateTimeImmutable $now): int
    {
        if (!$config->emailsEnabled()) {
            return 0;
        }
        $today = LocalTime::localDateKey($now);
        $rows = Sql::rows(
            $pdo,
            "SELECT p.id AS customerId, p.firstName, p.lastName, p.email, MAX(a.id) AS appointmentId
               FROM appointment a JOIN customer p ON p.id = a.customerId
              WHERE a.status IN ('CONFIRMED', 'COMPLETED') AND a.endsAt >= ? AND a.endsAt < ?
                AND p.anonymizedAt IS NULL AND p.remindersEnabled = 1
                AND NOT EXISTS (SELECT 1 FROM email_delivery d WHERE d.customerId = p.id AND d.kind = 'REVIEW_REQUEST')
              GROUP BY p.id, p.firstName, p.lastName, p.email ORDER BY p.id",
            [
                LocalTime::toDatabase(LocalTime::localDayBounds(LocalTime::addLocalDays($today, -3))['start']),
                LocalTime::toDatabase(LocalTime::localDayBounds($today)['start']),
            ],
        );
        $queued = 0;
        foreach ($rows as $row) {
            $id = Row::string($row, 'customerId');
            $greeting = trim((string) Row::nullableString($row, 'firstName')) ?: Row::string($row, 'lastName');
            $sent = Outbox::queue($pdo, 'REVIEW_REQUEST', Row::string($row, 'email'), Templates::reviewRequest($greeting, $config->siteOrigin), Row::string($row, 'appointmentId'), deduplicationKey: "review-request/{$id}", customerId: $id);
            $queued += $sent === null ? 0 : 1;
        }

        return $queued;
    }

    /**
     * Le rappel d'une visite, depuis ses soins encore confirmés : `true` mis en
     * file, `false` déjà fait, `null` rien à rappeler.
     *
     * @param ?DateTimeImmutable $announced heure d'arrivée du rappel remplacé :
     *   inchangée, le délai minimal ne s'applique plus.
     */
    public static function queueVisitReminder(PDO $pdo, Config $config, string $visitId, DateTimeImmutable $now, ?DateTimeImmutable $announced = null): ?bool
    {
        $members = Visit::membersOf($pdo, $visitId);
        if (!$config->emailsEnabled() || $members === [] || $members[0]->customerEmail === null) {
            return null;
        }
        $startsAt = $members[0]->startsAt;
        $kept = $announced !== null && $startsAt == $announced && $startsAt > $now;

        return $kept || self::isDue($startsAt, $now) ? self::queueReminder($pdo, $config, $members, $now) : null;
    }

    /**
     * Ce qu'un rappel de visite annonce, et à qui ; si l'un change avant
     * l'envoi, le message est refait.
     *
     * @param list<Appointment> $members
     */
    public static function visitSignature(array $members): string
    {
        return implode(',', array_map(static fn (Appointment $member): string => implode('@', [$member->id, $member->serviceId, LocalTime::toIso($member->startsAt), $member->customerEmail]), $members));
    }

    /**
     * Du délai minimal à la fin du deuxième jour ouvrable qui suit.
     *
     * @return array{DateTimeImmutable, DateTimeImmutable}
     */
    public static function reminderWindow(DateTimeImmutable $now): array
    {
        $through = LocalTime::addWorkingDays(LocalTime::localDateKey($now), self::REMINDER_WORKING_DAYS);

        return [$now->modify('+' . self::MINIMUM_REMINDER_LEAD_HOURS . ' hours'), LocalTime::localDayBounds($through)['end']];
    }

    private static function isDue(DateTimeImmutable $startsAt, DateTimeImmutable $now): bool
    {
        [$minimum, $end] = self::reminderWindow($now);

        return $startsAt >= $minimum && $startsAt < $end;
    }

    public static function isTomorrow(DateTimeImmutable $startsAt, DateTimeImmutable $now): bool
    {
        return LocalTime::localDateKey($startsAt) === LocalTime::addLocalDays(LocalTime::localDateKey($now), 1);
    }

    /** @param non-empty-list<Appointment> $members soins confirmés, par heure, avec une adresse */
    private static function queueReminder(PDO $pdo, Config $config, array $members, DateTimeImmutable $now): bool
    {
        $first = $members[0];
        $notifier = new MailNotifier(static fn (): PDO => $pdo, $config, new class ($now) implements \Arbeaute\Support\Clock {
            public function __construct(private DateTimeImmutable $now)
            {
            }

            public function now(): DateTimeImmutable
            {
                return $this->now;
            }
        });
        $deadline = $now < $first->customerChangeDeadline() ? $first->customerChangeDeadline() : null;
        // L'heure fait partie de la clé : un rendez-vous déplacé reçoit son nouveau rappel.
        $key = ($first->visitId === null ? $first->id : "visit/{$first->visitId}") . '/' . LocalTime::toIso($first->startsAt);
        $eve = self::isTomorrow($first->startsAt, $now);
        // Le jour même, un rattrapage ne répète pas « À demain ».
        if (!$eve && Sql::int($pdo, 'SELECT COUNT(*) FROM email_delivery WHERE deduplicationKey = ?', ["eve-reminder/{$key}"]) > 0) {
            return false;
        }

        return Outbox::queue(
            $pdo,
            $eve ? 'EVE_REMINDER' : 'APPOINTMENT_REMINDER',
            (string) $first->customerEmail,
            $notifier->buildReminder($members, $deadline, $eve),
            $first->id,
            appointmentStartsAt: $first->startsAt,
            deduplicationKey: ($eve ? 'eve-reminder' : 'appointment-reminder') . "/{$key}",
            visitSignature: $first->visitId === null ? null : self::visitSignature($members),
            customerId: $first->customerId,
        ) !== null;
    }

    /**
     * Le bilan d'Arzu. Le dimanche soir, la semaine écoulée est celle qui
     * contient aujourd'hui ; un passage tardif, le lundi, vise la veille.
     *
     * @return array{periodLabel: string, visitCount: int, queued: bool}
     */
    public static function queueWeeklyDigest(PDO $pdo, Config $config, DateTimeImmutable $now): array
    {
        $today = LocalTime::localDateKey($now);
        $anchor = LocalTime::localDayOfWeek($today) === 1 ? LocalTime::addLocalDays($today, -1) : $today;
        $days = LocalTime::localWeekDateKeys($anchor);
        $first = $days[0];
        $last = $days[count($days) - 1];
        $start = LocalTime::localDayBounds($first)['start'];
        $end = LocalTime::localDayBounds($last)['end'];
        $periodLabel = 'du ' . French::dayDate($start) . ' au ' . French::dayDate(LocalTime::localDayBounds($last)['start']);

        $rows = Sql::rows(
            $pdo,
            'SELECT COALESCE(a.visitId, a.id) AS visitKey, a.status, a.endsAt, a.serviceDurationMinutes, a.servicePriceCents, a.hasRealdeals, a.serviceNameSnapshot, c.name AS categoryName,
                    rp.packagePriceCents AS recognisedPriceCents, ps.id AS packageSessionId
               FROM appointment a JOIN service s ON s.id = a.serviceId LEFT JOIN service_category c ON c.id = s.categoryId
               LEFT JOIN customer_package rp ON rp.revenueAppointmentId = a.id LEFT JOIN package_session ps ON ps.appointmentId = a.id
              WHERE a.startsAt >= ? AND a.startsAt < ?',
            [LocalTime::toDatabase($start), LocalTime::toDatabase($end)],
        );
        $summary = self::summary($rows, $now);
        $upcoming = Sql::int($pdo, "SELECT COUNT(DISTINCT COALESCE(visitId, id)) FROM appointment WHERE status = 'CONFIRMED' AND startsAt >= ? AND startsAt < ?", [
            LocalTime::toDatabase(LocalTime::localDayBounds(LocalTime::addLocalDays($first, 7))['start']),
            LocalTime::toDatabase(LocalTime::localDayBounds(LocalTime::addLocalDays($last, 7))['end']),
        ]);
        if (!$config->emailsEnabled() || $config->adminNotificationEmail === '') {
            return ['periodLabel' => $periodLabel, 'visitCount' => $summary['visitCount'], 'queued' => false];
        }
        $mail = Templates::weeklyDigest([...$summary, 'periodLabel' => $periodLabel, 'workedLabel' => self::workedDuration($summary['workedMinutes']), 'upcomingCount' => $upcoming], $config->siteOrigin);
        $queued = Outbox::queue($pdo, 'WEEKLY_DIGEST', $config->adminNotificationEmail, $mail, deduplicationKey: "weekly-digest/{$first}");

        return ['periodLabel' => $periodLabel, 'visitCount' => $summary['visitCount'], 'queued' => $queued !== null];
    }

    /**
     * Un rendez-vous confirmé dont l'heure est passée est une visite réalisée :
     * le montant annoncé est du réalisé, pas du prévu.
     *
     * @param list<array<string, mixed>> $rows
     * @return array{visitCount: int, workedMinutes: int, revenueCents: int, noShowCount: int, topServiceLabel: ?string}
     */
    public static function summary(array $rows, DateTimeImmutable $now): array
    {
        $realised = array_values(array_filter($rows, static fn (array $row): bool => Row::string($row, 'status') === 'CONFIRMED' && LocalTime::fromDatabase(Row::string($row, 'endsAt')) <= $now));
        $counts = [];
        foreach ($realised as $row) {
            $label = French::serviceLabel(Row::string($row, 'serviceNameSnapshot'), Row::nullableString($row, 'categoryName'));
            $counts[$label] = ($counts[$label] ?? 0) + 1;
        }
        // À égalité, le premier par ordre alphabétique : le bilan ne change pas d'avis.
        uksort($counts, static fn (string|int $a, string|int $b): int => [$counts[$b], (string) $a] <=> [$counts[$a], (string) $b]);

        return [
            'visitCount' => self::countVisits($realised),
            'workedMinutes' => array_sum(array_map(static fn (array $row): int => Row::int($row, 'serviceDurationMinutes'), $realised)),
            'revenueCents' => array_sum(array_map(static fn (array $row): int => PackageRules::appointmentRevenueCents(
                Row::int($row, 'servicePriceCents'),
                Row::bool($row, 'hasRealdeals'),
                $row['recognisedPriceCents'] === null ? null : Row::int($row, 'recognisedPriceCents'),
                Row::nullableString($row, 'packageSessionId') !== null,
            ), $realised)),
            'noShowCount' => self::countVisits(array_filter($rows, static fn (array $row): bool => Row::string($row, 'status') === 'NO_SHOW')),
            'topServiceLabel' => $counts === [] ? null : (string) array_key_first($counts),
        ];
    }

    /** @param array<array<string, mixed>> $rows */
    private static function countVisits(array $rows): int
    {
        return count(array_unique(array_map(static fn (array $row): string => Row::string($row, 'visitKey'), $rows)));
    }

    /** « 6 h 30 », « 45 min » — jamais « 390 minutes ». */
    public static function workedDuration(int $minutes): string
    {
        if ($minutes < 60) {
            return "{$minutes} min";
        }
        $rest = $minutes % 60;

        return intdiv($minutes, 60) . ' h' . ($rest === 0 ? '' : sprintf(' %02d', $rest));
    }
}
