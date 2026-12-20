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
    /** Un rendez-vous dans moins de deux heures ne reçoit plus de rappel. */
    private const int MINIMUM_REMINDER_LEAD_HOURS = 2;

    /**
     * Rappels du reste d'aujourd'hui et de demain : le passage du matin vise la
     * veille ; un rendez-vous ajouté tard ou un échec est rattrapé le jour même.
     *
     * @return array{queued: int, skipped: int, withoutEmail: int}
     */
    public static function queueReminders(PDO $pdo, Config $config, DateTimeImmutable $now): array
    {
        $report = ['queued' => 0, 'skipped' => 0, 'withoutEmail' => 0];
        if (!$config->emailsEnabled()) {
            return $report;
        }
        $through = LocalTime::addLocalDays(LocalTime::localDateKey($now), 1);
        $end = LocalTime::localDayBounds($through)['end'];
        $minimum = $now->modify('+' . self::MINIMUM_REMINDER_LEAD_HOURS . ' hours');
        $rows = Sql::rows(
            $pdo,
            "SELECT a.*, c.name AS categoryName FROM appointment a JOIN service s ON s.id = a.serviceId LEFT JOIN service_category c ON c.id = s.categoryId
              WHERE a.status = 'CONFIRMED' AND a.startsAt >= ? AND a.startsAt < ? ORDER BY a.startsAt",
            [LocalTime::toDatabase($minimum), LocalTime::toDatabase($end)],
        );
        $notifier = new MailNotifier(static fn (): PDO => $pdo, $config, new class ($now) implements \Arbeaute\Support\Clock {
            public function __construct(private DateTimeImmutable $now)
            {
            }

            public function now(): DateTimeImmutable
            {
                return $this->now;
            }
        });
        foreach ($rows as $row) {
            $appointment = Appointment::fromRow($row);
            if ($appointment->customerEmail === null) {
                $report['withoutEmail']++;
                continue;
            }
            $deadline = LocalTime::canCustomerChangeAppointment($appointment->startsAt, $now) ? LocalTime::customerChangeDeadline($appointment->startsAt) : null;
            $mail = Templates::reminder(MailNotifier::mailData($appointment, $notifier->packageContext($appointment->id)), $deadline, $config->siteOrigin);
            $queued = Outbox::queue(
                $pdo,
                'APPOINTMENT_REMINDER',
                $appointment->customerEmail,
                $mail,
                $appointment->id,
                appointmentStartsAt: $appointment->startsAt,
                // L'heure fait partie de la clé : un rendez-vous déplacé reçoit son nouveau rappel.
                deduplicationKey: 'appointment-reminder/' . $appointment->id . '/' . LocalTime::toIso($appointment->startsAt),
            );
            $report[$queued === null ? 'skipped' : 'queued']++;
        }

        return $report;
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
            'SELECT a.status, a.endsAt, a.serviceDurationMinutes, a.servicePriceCents, a.hasRealdeals, a.serviceNameSnapshot, c.name AS categoryName,
                    rp.packagePriceCents AS recognisedPriceCents, ps.id AS packageSessionId
               FROM appointment a JOIN service s ON s.id = a.serviceId LEFT JOIN service_category c ON c.id = s.categoryId
               LEFT JOIN customer_package rp ON rp.revenueAppointmentId = a.id LEFT JOIN package_session ps ON ps.appointmentId = a.id
              WHERE a.startsAt >= ? AND a.startsAt < ?',
            [LocalTime::toDatabase($start), LocalTime::toDatabase($end)],
        );
        $summary = self::summary($rows, $now);
        $upcoming = Sql::int($pdo, "SELECT COUNT(*) FROM appointment WHERE status = 'CONFIRMED' AND startsAt >= ? AND startsAt < ?", [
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
            'visitCount' => count($realised),
            'workedMinutes' => array_sum(array_map(static fn (array $row): int => Row::int($row, 'serviceDurationMinutes'), $realised)),
            'revenueCents' => array_sum(array_map(static fn (array $row): int => PackageRules::appointmentRevenueCents(
                Row::int($row, 'servicePriceCents'),
                Row::bool($row, 'hasRealdeals'),
                $row['recognisedPriceCents'] === null ? null : Row::int($row, 'recognisedPriceCents'),
                Row::nullableString($row, 'packageSessionId') !== null,
            ), $realised)),
            'noShowCount' => count(array_filter($rows, static fn (array $row): bool => Row::string($row, 'status') === 'NO_SHOW')),
            'topServiceLabel' => $counts === [] ? null : (string) array_key_first($counts),
        ];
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
