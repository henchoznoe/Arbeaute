<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Mail;

use Arbeaute\Config;
use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use Arbeaute\Mail\Mailer;
use Arbeaute\Mail\Outbox;
use Arbeaute\Mail\ScheduledMail;
use Arbeaute\Mail\SmtpMailer;
use Arbeaute\Notifications\MailNotifier;
use Arbeaute\Reservation\Appointment;
use Arbeaute\Reservation\LateRequest;
use Arbeaute\Reservation\LocalTime;
use Arbeaute\Tests\Database\DatabaseTestCase;
use Arbeaute\Tests\Support\FakeMailer;
use Arbeaute\Tests\Support\FixedClock;
use DateTimeImmutable;

/** File d'envoi, débit, reprises, rappels, bilan et contexte de forfait. */
final class OutboxTest extends DatabaseTestCase
{
    private const array MAIL = ['subject' => 'Objet', 'text' => 'Texte', 'html' => '<p>HTML</p>'];

    private FakeMailer $mailer;
    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo->exec('DELETE FROM email_delivery');
        $this->mailer = new FakeMailer();
        $this->now = new DateTimeImmutable('2026-08-16T06:00:00.000Z');
        $this->bookableInstitute();
    }

    private static function config(int $perMinute = 10, int $daily = 100): Config
    {
        return new Config('test', 'https://www.arbeaute-bulle.test', 'test', mailHost: 'smtp.test', adminNotificationEmail: 'arzu@example.ch', mailDailyLimit: $daily, mailPerMinute: $perMinute);
    }

    public function testSendsInOrderWithinThePerMinuteCapAndForgetsTheBody(): void
    {
        foreach (['a@example.ch', 'b@example.ch', 'c@example.ch'] as $to) {
            Outbox::queue($this->pdo, 'BOOKING_CONFIRMATION', $to, self::MAIL, attachments: [['filename' => 'rendez-vous.ics', 'contentType' => 'text/calendar', 'content' => "BEGIN:VCALENDAR\r\n"]]);
        }
        self::assertSame(['sent' => 2, 'failed' => 0, 'deferred' => 1], Outbox::drain($this->pdo, $this->mailer, self::config(perMinute: 2), $this->now));
        self::assertCount(2, $this->mailer->sent);
        self::assertSame("BEGIN:VCALENDAR\r\n", $this->mailer->sent[0]['attachments'][0]['content']);
        self::assertSame(0, $this->rowCount('email_delivery', "status = 'SENT' AND payload IS NOT NULL"));
        // Une minute plus tard, le troisième part.
        Outbox::drain($this->pdo, $this->mailer, self::config(perMinute: 2), $this->now->modify('+61 seconds'));
        self::assertCount(3, $this->mailer->sent);
        self::assertSame(['sentToday' => 3, 'sentLastMinute' => 1, 'waiting' => 0], Outbox::usage($this->pdo, $this->now->modify('+61 seconds')));
    }

    public function testRetriesTwiceThenGivesUpWithoutKeepingTheBody(): void
    {
        Outbox::queue($this->pdo, 'BOOKING_CONFIRMATION', 'a@example.ch', self::MAIL);
        $this->mailer->failure = 'SMTP connect() failed.';
        Outbox::drain($this->pdo, $this->mailer, self::config(), $this->now);
        // Échec passager : il attend un quart d'heure avant le prochain essai.
        self::assertSame(['sent' => 0, 'failed' => 0, 'deferred' => 0], Outbox::drain($this->pdo, $this->mailer, self::config(), $this->now->modify('+5 minutes')));
        Outbox::drain($this->pdo, $this->mailer, self::config(), $this->now->modify('+16 minutes'));
        Outbox::drain($this->pdo, $this->mailer, self::config(), $this->now->modify('+32 minutes'));
        $row = Sql::rows($this->pdo, 'SELECT status, attempts, error, payload IS NULL AS forgotten FROM email_delivery')[0] ?? [];
        self::assertSame(['FAILED', 3, 'SMTP connect() failed.', 1], [$row['status'] ?? null, $row['attempts'] ?? null, $row['error'] ?? null, $row['forgotten'] ?? null]);
    }

    /** Coordonnées effacées pendant que le serveur répond : son refus cite l'adresse. */
    public function testAFailureAfterErasureDoesNotBringTheAddressBack(): void
    {
        Outbox::queue($this->pdo, 'BOOKING_CONFIRMATION', 'a@example.ch', self::MAIL);
        $mailer = new class ($this->pdo) implements Mailer {
            public function __construct(private \PDO $pdo)
            {
            }

            public function send(string $to, string $subject, string $text, string $html, array $attachments = []): string
            {
                $this->pdo->exec("UPDATE email_delivery SET status = 'SKIPPED', payload = NULL");
                throw new \RuntimeException("recipients failed: {$to}");
            }
        };

        Outbox::drain($this->pdo, $mailer, self::config(), $this->now);

        self::assertSame(1, $this->rowCount('email_delivery', "status = 'SKIPPED' AND error IS NULL"));
    }

    public function testQueuesRemindersOnceAndDropsThoseThatNoLongerHold(): void
    {
        // Demain 8 h et 10 h (heure suisse) ; après-demain, hors fenêtre.
        $this->appointment('rdv1', '2026-08-17 06:00:00.000', '2026-08-17 06:30:00.000', ['customerEmail' => 'a@example.ch', 'customerFirstName' => 'Léa']);
        $this->appointment('rdv2', '2026-08-17 08:00:00.000', '2026-08-17 08:30:00.000', ['customerEmail' => 'b@example.ch']);
        $this->appointment('rdv3', '2026-08-17 09:00:00.000', '2026-08-17 09:30:00.000');
        $this->appointment('loin', '2026-08-19 06:00:00.000', '2026-08-19 06:30:00.000', ['customerEmail' => 'c@example.ch']);

        self::assertSame(['queued' => 2, 'skipped' => 0, 'withoutEmail' => 1], ScheduledMail::queueReminders($this->pdo, self::config(), $this->now));
        self::assertSame(['queued' => 0, 'skipped' => 2, 'withoutEmail' => 1], ScheduledMail::queueReminders($this->pdo, self::config(), $this->now));
        $this->pdo->exec("UPDATE appointment SET status = 'CANCELLED' WHERE id = 'rdv2'");

        Outbox::drain($this->pdo, $this->mailer, self::config(), $this->now);
        self::assertSame(['a@example.ch'], array_column($this->mailer->sent, 'to'));
        self::assertSame('À demain, 08:00', $this->mailer->sent[0]['subject']);
        self::assertStringContainsString('Bonjour Léa,', $this->mailer->sent[0]['text']);
        // Le rappel devenu faux garde une trace, sans corps et sans bloquer un nouveau rappel.
        self::assertSame(1, $this->rowCount('email_delivery', "appointmentId = 'rdv2'"));
        self::assertSame(1, $this->rowCount('email_delivery', "appointmentId = 'rdv2' AND status = 'SKIPPED' AND payload IS NULL AND deduplicationKey IS NULL"));
    }

    public function testWeeklyDigestCountsRealisedVisitsOncePerWeek(): void
    {
        $sunday = new DateTimeImmutable('2026-08-16T18:00:00.000Z');
        $this->appointment('lundi', '2026-08-10 06:00:00.000', '2026-08-10 07:00:00.000', ['serviceDurationMinutes' => 60, 'servicePriceCents' => 9_000]);
        $this->appointment('mardi', '2026-08-11 06:00:00.000', '2026-08-11 06:30:00.000', ['serviceDurationMinutes' => 30, 'servicePriceCents' => 5_000, 'hasRealdeals' => 1]);
        $this->appointment('absente', '2026-08-12 06:00:00.000', '2026-08-12 06:30:00.000', ['status' => 'NO_SHOW']);
        $this->appointment('suivante', '2026-08-18 06:00:00.000', '2026-08-18 06:30:00.000');

        $report = ScheduledMail::queueWeeklyDigest($this->pdo, self::config(), $sunday);
        self::assertSame(['periodLabel' => 'du 10 août 2026 au 16 août 2026', 'visitCount' => 2, 'queued' => true], $report);
        self::assertFalse(ScheduledMail::queueWeeklyDigest($this->pdo, self::config(), $sunday->modify('+30 minutes'))['queued']);
        // Lancé lundi matin par erreur : il vise encore la semaine écoulée.
        self::assertSame('du 10 août 2026 au 16 août 2026', ScheduledMail::queueWeeklyDigest($this->pdo, self::config(), new DateTimeImmutable('2026-08-17T05:00:00.000Z'))['periodLabel']);

        Outbox::drain($this->pdo, $this->mailer, self::config(), $sunday);
        self::assertSame('arzu@example.ch', $this->mailer->sent[0]['to']);
        self::assertSame('Votre semaine : 2 personnes reçues', $this->mailer->sent[0]['subject']);
        $text = str_replace("\u{00A0}", ' ', $this->mailer->sent[0]['text']);
        foreach (['Temps de soin : 1 h 30', 'Montant réalisé : 90 CHF', 'Absences notées : 1', 'Semaine qui commence : 1 rendez-vous'] as $expected) {
            self::assertStringContainsString($expected, $text);
        }
        self::assertSame('6 h 05', ScheduledMail::workedDuration(365));
    }

    public function testRemindsOncePerVisit(): void
    {
        $this->visit('v1', ['a' => ['2026-08-17 06:00:00.000', '2026-08-17 06:30:00.000'], 'b' => ['2026-08-17 06:30:00.000', '2026-08-17 07:00:00.000']]);

        self::assertSame(['queued' => 1, 'skipped' => 0, 'withoutEmail' => 0], ScheduledMail::queueReminders($this->pdo, self::config(), $this->now));
        self::assertSame(['queued' => 0, 'skipped' => 1, 'withoutEmail' => 0], ScheduledMail::queueReminders($this->pdo, self::config(), $this->now));
        Outbox::drain($this->pdo, $this->mailer, self::config(), $this->now);

        self::assertCount(1, $this->mailer->sent);
        self::assertSame('À demain, 08:00', $this->mailer->sent[0]['subject']);
        self::assertStringContainsString('08:00 Visage — Soin', $this->mailer->sent[0]['text']);
        self::assertStringContainsString('08:30 Visage — Soin', $this->mailer->sent[0]['text']);
    }

    public function testRebuildsAReminderWhenAServiceIsCancelledBeforeSending(): void
    {
        $this->visit('v1', ['a' => ['2026-08-17 06:00:00.000', '2026-08-17 06:30:00.000'], 'b' => ['2026-08-17 06:30:00.000', '2026-08-17 07:00:00.000']]);
        ScheduledMail::queueReminders($this->pdo, self::config(), $this->now);
        $this->pdo->exec("UPDATE appointment SET status = 'CANCELLED' WHERE id = 'a'");

        Outbox::drain($this->pdo, $this->mailer, self::config(), $this->now);
        Outbox::drain($this->pdo, $this->mailer, self::config(), $this->now);

        self::assertCount(1, $this->mailer->sent);
        self::assertSame('À demain, 08:30', $this->mailer->sent[0]['subject']);
        self::assertStringNotContainsString('08:00', $this->mailer->sent[0]['text']);
        self::assertSame(1, $this->rowCount('email_delivery', "status <> 'SKIPPED'"));
    }

    public function testRebuildsAReminderAtTheSameHourDespiteTheSkippedOne(): void
    {
        $this->visit('v1', ['a' => ['2026-08-17 06:00:00.000', '2026-08-17 06:30:00.000'], 'b' => ['2026-08-17 06:30:00.000', '2026-08-17 07:00:00.000']]);
        ScheduledMail::queueReminders($this->pdo, self::config(), $this->now);
        $this->pdo->exec("UPDATE appointment SET status = 'CANCELLED' WHERE id = 'b'");

        Outbox::drain($this->pdo, $this->mailer, self::config(), $this->now);
        Outbox::drain($this->pdo, $this->mailer, self::config(), $this->now);

        self::assertCount(1, $this->mailer->sent);
        self::assertSame(1, $this->rowCount('email_delivery', "status = 'SKIPPED'"));
        self::assertSame(1, $this->rowCount('email_delivery', "status = 'SENT'"));
    }

    public function testKnowsWhichCustomerEachMessageIsFor(): void
    {
        $this->customer('cus', 'a@example.ch');
        foreach (['rdv' => '06', 'rdv2' => '08'] as $id => $hour) {
            $this->appointment($id, "2026-08-17 {$hour}:00:00.000", "2026-08-17 {$hour}:30:00.000", ['customerId' => 'cus', 'customerEmail' => 'a@example.ch']);
        }
        $pdo = $this->pdo;
        $notifier = new MailNotifier(static fn () => $pdo, self::config(), new FixedClock($this->now));
        [$first, $second] = array_map(fn (string $id): Appointment => Appointment::find($this->pdo, $id) ?? self::fail(), ['rdv', 'rdv2']);
        $request = new LateRequest('dem', 'svc', 'cus', new DateTimeImmutable('2026-08-17T06:00:00.000Z'), 'Soin', 'Visage', 9_000, 30, null, false, null, 'PENDING', null, null, $this->now);

        $notifier->appointmentConfirmed($first);
        $notifier->appointmentSeriesConfirmed([$first, $second]);
        $notifier->lateRequestSubmitted($request, 'a@example.ch', 'Léa', 'Dupont', '079 000 00 00');
        $notifier->lateRequestDeclined($request, 'a@example.ch', 'Léa', 'Dupont', null);
        $notifier->lateRequestExpired($request, 'a@example.ch', 'Léa', 'Dupont');
        ScheduledMail::queueReminders($this->pdo, self::config(), $this->now);
        ScheduledMail::queueWeeklyDigest($this->pdo, self::config(), $this->now);

        $customers = [];
        foreach (Sql::rows($this->pdo, 'SELECT DISTINCT kind, customerId FROM email_delivery') as $row) {
            $customers[Row::string($row, 'kind')] = $row['customerId'];
        }
        ksort($customers);
        self::assertSame(['BOOKING_CONFIRMATION' => 'cus', 'EVE_REMINDER' => 'cus', 'LATE_REQUEST_DECLINED' => 'cus', 'LATE_REQUEST_EXPIRED' => 'cus', 'LATE_REQUEST_RECEIVED' => 'cus', 'LATE_REQUEST_SUBMITTED' => null, 'WEEKLY_DIGEST' => null], $customers);
    }

    public function testRebuildsAReminderWhenAServiceIsReplacedBeforeSending(): void
    {
        $this->visit('v1', ['a' => ['2026-08-17 06:00:00.000', '2026-08-17 06:30:00.000'], 'b' => ['2026-08-17 06:30:00.000', '2026-08-17 07:00:00.000']]);
        ScheduledMail::queueReminders($this->pdo, self::config(), $this->now);
        $this->service('cils', ['categoryId' => 'cat']);
        $this->pdo->exec("UPDATE appointment SET serviceId = 'cils', serviceNameSnapshot = 'Cils' WHERE id = 'b'");

        Outbox::drain($this->pdo, $this->mailer, self::config(), $this->now);
        Outbox::drain($this->pdo, $this->mailer, self::config(), $this->now);

        self::assertCount(1, $this->mailer->sent);
        self::assertStringContainsString('08:30 Visage — Cils', $this->mailer->sent[0]['text']);
        self::assertStringNotContainsString('08:30 Visage — Soin', $this->mailer->sent[0]['text']);
    }

    public function testRemindsOnlyTheNewPersonOfAReassignedVisit(): void
    {
        $this->visit('v1', ['a' => ['2026-08-17 06:00:00.000', '2026-08-17 06:30:00.000'], 'b' => ['2026-08-17 06:30:00.000', '2026-08-17 07:00:00.000']]);
        ScheduledMail::queueReminders($this->pdo, self::config(), $this->now);
        $this->pdo->exec("UPDATE appointment SET customerFirstName = 'Zoé', customerEmail = 'zoe@example.ch'");

        Outbox::drain($this->pdo, $this->mailer, self::config(), $this->now);
        Outbox::drain($this->pdo, $this->mailer, self::config(), $this->now);

        self::assertSame(['zoe@example.ch'], array_column($this->mailer->sent, 'to'));
        self::assertStringContainsString('Bonjour Zoé,', $this->mailer->sent[0]['text']);
        self::assertSame(0, $this->rowCount('email_delivery', "recipient = 'a@example.ch' AND status <> 'SKIPPED'"));
    }

    public function testKeepsAStaleReminderWhenItsReplacementCannotBeQueued(): void
    {
        $this->visit('v1', ['a' => ['2026-08-18 08:00:00.000', '2026-08-18 08:30:00.000'], 'b' => ['2026-08-18 08:30:00.000', '2026-08-18 09:00:00.000']]);
        ScheduledMail::queueReminders($this->pdo, self::config(), $this->now);
        $this->pdo->exec("UPDATE appointment SET status = 'CANCELLED' WHERE id = 'b'");
        // Un octet invalide dans l'adresse du site empêche d'écrire le nouveau message.
        $broken = new Config('test', "https://\xff.test", 'test', mailHost: 'smtp.test');

        // Une confirmation derrière lui dans la file doit partir quand même.
        Outbox::queue($this->pdo, 'BOOKING_CONFIRMATION', 'b@example.ch', self::MAIL);
        $log = ini_set('error_log', '/dev/null');

        self::assertSame(['sent' => 1, 'failed' => 1, 'deferred' => 0], Outbox::drain($this->pdo, $this->mailer, $broken, $this->now));
        ini_set('error_log', (string) $log);
        self::assertSame(['b@example.ch'], array_column($this->mailer->sent, 'to'));
        self::assertSame(1, $this->rowCount('email_delivery', "status = 'PENDING'"));

        Outbox::drain($this->pdo, $this->mailer, self::config(), $this->now);
        Outbox::drain($this->pdo, $this->mailer, self::config(), $this->now);
        self::assertCount(2, $this->mailer->sent);
        self::assertStringNotContainsString('10:30', $this->mailer->sent[1]['text']);
    }

    /** Même arrivée : le message refait part même à moins de deux heures du soin. */
    public function testKeepsTheReminderOfAnUnchangedArrivalRebuiltLate(): void
    {
        $this->visit('v1', ['a' => ['2026-08-16 09:00:00.000', '2026-08-16 09:30:00.000'], 'b' => ['2026-08-16 09:30:00.000', '2026-08-16 10:00:00.000']]);
        ScheduledMail::queueReminders($this->pdo, self::config(), $this->now);
        $this->pdo->exec("UPDATE appointment SET status = 'CANCELLED' WHERE id = 'b'");
        $later = $this->now->modify('+2 hours');

        Outbox::drain($this->pdo, $this->mailer, self::config(), $later);
        Outbox::drain($this->pdo, $this->mailer, self::config(), $later);

        self::assertCount(1, $this->mailer->sent);
        self::assertStringNotContainsString('11:30', $this->mailer->sent[0]['text']);
    }

    public function testDoesNotRemindAVisitMovedOutOfTheWindow(): void
    {
        $this->visit('v1', ['a' => ['2026-08-17 06:00:00.000', '2026-08-17 06:30:00.000'], 'b' => ['2026-08-17 06:30:00.000', '2026-08-17 07:00:00.000']]);
        ScheduledMail::queueReminders($this->pdo, self::config(), $this->now);
        $this->pdo->exec("UPDATE appointment SET startsAt = startsAt + INTERVAL 28 DAY, endsAt = endsAt + INTERVAL 28 DAY");

        Outbox::drain($this->pdo, $this->mailer, self::config(), $this->now);
        Outbox::drain($this->pdo, $this->mailer, self::config(), $this->now);

        self::assertSame([], $this->mailer->sent);
        self::assertSame(0, $this->rowCount('email_delivery', "status <> 'SKIPPED'"));
    }

    public function testDropsTheReminderOfAFullyCancelledVisit(): void
    {
        $this->visit('v1', ['a' => ['2026-08-17 06:00:00.000', '2026-08-17 06:30:00.000'], 'b' => ['2026-08-17 06:30:00.000', '2026-08-17 07:00:00.000']]);
        ScheduledMail::queueReminders($this->pdo, self::config(), $this->now);
        $this->pdo->exec("UPDATE appointment SET status = 'CANCELLED'");

        Outbox::drain($this->pdo, $this->mailer, self::config(), $this->now);

        self::assertSame([], $this->mailer->sent);
        self::assertSame(0, $this->rowCount('email_delivery', "status <> 'SKIPPED'"));
    }

    public function testDoesNotRemindForTheRestOfAVisitStartingSoon(): void
    {
        $this->visit('v1', ['a' => ['2026-08-16 07:00:00.000', '2026-08-16 07:30:00.000'], 'b' => ['2026-08-16 08:30:00.000', '2026-08-16 09:00:00.000']]);

        self::assertSame(['queued' => 0, 'skipped' => 0, 'withoutEmail' => 0], ScheduledMail::queueReminders($this->pdo, self::config(), $this->now));
    }

    public function testCountsAVisitOnceInTheWeeklyDigest(): void
    {
        $sunday = new DateTimeImmutable('2026-08-16T18:00:00.000Z');
        $priced = ['serviceDurationMinutes' => 30, 'servicePriceCents' => 3_000];
        $this->appointment('a', '2026-08-10 06:00:00.000', '2026-08-10 06:30:00.000', ['visitId' => 'v1'] + $priced);
        $this->appointment('b', '2026-08-10 06:30:00.000', '2026-08-10 07:00:00.000', ['visitId' => 'v1'] + $priced);
        $this->appointment('seul', '2026-08-11 06:00:00.000', '2026-08-11 06:30:00.000', $priced);
        foreach (['v2' => ['2026-08-12', 'NO_SHOW'], 'v3' => ['2026-08-18', 'CONFIRMED']] as $visit => [$day, $status]) {
            $this->appointment("{$visit}a", "{$day} 06:00:00.000", "{$day} 06:30:00.000", ['visitId' => $visit, 'status' => $status]);
            $this->appointment("{$visit}b", "{$day} 06:30:00.000", "{$day} 07:00:00.000", ['visitId' => $visit, 'status' => $status]);
        }

        self::assertSame(2, ScheduledMail::queueWeeklyDigest($this->pdo, self::config(), $sunday)['visitCount']);
        Outbox::drain($this->pdo, $this->mailer, self::config(), $sunday);
        $text = str_replace("\u{00A0}", ' ', $this->mailer->sent[0]['text']);
        foreach (['Temps de soin : 1 h 30', 'Montant réalisé : 90 CHF', 'Absences notées : 1', 'Semaine qui commence : 1 rendez-vous'] as $expected) {
            self::assertStringContainsString($expected, $text);
        }
    }

    /** @param array<string, array{string, string}> $services */
    private function visit(string $visitId, array $services): void
    {
        foreach ($services as $id => [$startsAt, $endsAt]) {
            $this->appointment($id, $startsAt, $endsAt, ['visitId' => $visitId, 'customerEmail' => 'a@example.ch']);
        }
    }

    public function testNotifierFindsThePackageAndAttachesTheCalendar(): void
    {
        $this->customer('cus');
        $this->appointment('rdv', '2026-08-17 06:00:00.000', '2026-08-17 06:30:00.000', ['customerId' => 'cus', 'customerEmail' => 'a@example.ch']);
        $this->insert('customer_package', ['id' => 'cp', 'customerId' => 'cus', 'packageNameSnapshot' => 'Forfait éclat', 'packagePriceCents' => 40_000, 'sessionCountSnapshot' => 5, 'validityMonthsSnapshot' => 12, 'installmentCount' => 2, 'revenueAppointmentId' => 'rdv']);
        $this->insert('customer_package_service', ['customerPackageId' => 'cp', 'serviceId' => 'svc']);
        $this->insert('package_session', ['id' => 'ps', 'customerPackageId' => 'cp', 'appointmentId' => 'rdv']);
        $pdo = $this->pdo;
        $notifier = new MailNotifier(static fn () => $pdo, self::config(), new FixedClock($this->now));
        $appointment = Appointment::find($this->pdo, 'rdv');
        self::assertNotNull($appointment);

        self::assertSame('a@example.ch', $notifier->appointmentConfirmed($appointment));
        $this->appointment('sans', '2026-08-18 06:00:00.000', '2026-08-18 06:30:00.000');
        $withoutEmail = Appointment::find($this->pdo, 'sans');
        self::assertNotNull($withoutEmail);
        self::assertNull($notifier->appointmentCancelled($withoutEmail));
        self::assertTrue($notifier->hasQueued());
        Outbox::drain($this->pdo, $this->mailer, self::config(), $this->now);
        self::assertSame('Forfait confirmé : lundi 17 août à 08:00', $this->mailer->sent[0]['subject']);
        self::assertSame('rendez-vous.ics', $this->mailer->sent[0]['attachments'][0]['filename']);
        self::assertStringContainsString('SUMMARY:Forfait éclat — Visage — Soin — Arbeauté', str_replace("\r\n ", '', $this->mailer->sent[0]['attachments'][0]['content']));
    }

    /** Un vrai envoi SMTP vers Mailpit, le serveur de test de compose.yaml. */
    public function testDeliversThroughSmtpToMailpit(): void
    {
        $mailpit = @file_get_contents('http://mailpit:8025/api/v1/info');
        if ($mailpit === false) {
            self::markTestSkipped('Mailpit absent : envoi SMTP réel non testé.');
        }
        $config = new Config('test', 'https://www.arbeaute-bulle.test', 'test', mailHost: 'mailpit', mailPort: 1025, mailEncryption: '');
        $subject = 'Test Outbox ' . bin2hex(random_bytes(4));
        $id = (new SmtpMailer($config))->send('cliente@example.ch', $subject, 'Bonjour Léa', '<p>Bonjour Léa</p>', [['filename' => 'rendez-vous.ics', 'contentType' => 'text/calendar', 'content' => "BEGIN:VCALENDAR\r\nEND:VCALENDAR\r\n"]]);
        self::assertNotSame('', $id);
        $search = json_decode((string) file_get_contents('http://mailpit:8025/api/v1/search?query=' . rawurlencode('subject:"' . $subject . '"')), true);
        self::assertIsArray($search);
        self::assertSame(1, $search['messages_count'] ?? null);
        $message = is_array($search['messages'] ?? null) && is_array($search['messages'][0] ?? null) ? $search['messages'][0] : [];
        self::assertSame('noreply@arbeaute-bulle.ch', is_array($message['From'] ?? null) ? ($message['From']['Address'] ?? null) : null);
        self::assertSame(1, $message['Attachments'] ?? null);

        // Recette : le message part à l'adresse de redirection, jamais à la cliente.
        $recette = new Config('test', 'https://www.arbeaute-bulle.test', 'test', mailHost: 'mailpit', mailPort: 1025, mailEncryption: '', mailRedirectTo: 'noe@example.ch');
        (new SmtpMailer($recette))->send('vraie.cliente@example.ch', $subject . ' redirigé', 'Texte', '<p>Texte</p>');
        $redirected = json_decode((string) file_get_contents('http://mailpit:8025/api/v1/search?query=' . rawurlencode('to:noe@example.ch subject:"redirigé"')), true);
        self::assertIsArray($redirected);
        $first = is_array($redirected['messages'] ?? null) && is_array($redirected['messages'][0] ?? null) ? $redirected['messages'][0] : [];
        self::assertSame("[Recette → vraie.cliente@example.ch] {$subject} redirigé", $first['Subject'] ?? null);
        $toCustomer = json_decode((string) file_get_contents('http://mailpit:8025/api/v1/search?query=' . rawurlencode('to:vraie.cliente@example.ch')), true);
        self::assertSame(0, is_array($toCustomer) ? ($toCustomer['messages_count'] ?? null) : null);
    }

    public function testAttachesOneCalendarEventPerVisit(): void
    {
        $this->appointment('a', '2026-08-17 06:00:00.000', '2026-08-17 06:30:00.000', ['customerEmail' => 'a@example.ch', 'visitId' => 'v1']);
        $this->appointment('b', '2026-08-17 06:30:00.000', '2026-08-17 07:00:00.000', ['customerEmail' => 'a@example.ch', 'visitId' => 'v1']);
        $this->appointment('c', '2026-08-24 06:00:00.000', '2026-08-24 06:30:00.000', ['customerEmail' => 'a@example.ch']);
        [$a, $b, $c] = array_map(fn (string $id): Appointment => Appointment::find($this->pdo, $id) ?? self::fail(), ['a', 'b', 'c']);
        $pdo = $this->pdo;
        $notifier = new MailNotifier(static fn () => $pdo, self::config(), new FixedClock($this->now));

        self::assertSame('a@example.ch', $notifier->bookingConfirmed([[$a, $b], [$c]]));
        Outbox::drain($this->pdo, $this->mailer, self::config(), $this->now);

        self::assertCount(1, $this->mailer->sent);
        self::assertCount(1, $this->mailer->sent[0]['attachments']);
        $ics = str_replace("\r\n ", '', $this->mailer->sent[0]['attachments'][0]['content']);
        self::assertSame([1, 2, 1], [substr_count($ics, 'BEGIN:VCALENDAR'), substr_count($ics, 'BEGIN:VEVENT'), substr_count($ics, 'END:VCALENDAR')]);
        self::assertStringContainsString('UID:v1@arbeaute-bulle.ch', $ics);
        self::assertStringContainsString('UID:c@arbeaute-bulle.ch', $ics);
        self::assertStringContainsString('SUMMARY:Visage — Soin + Visage — Soin — Arbeauté', $ics);
        self::assertStringContainsString("180\u{00A0}CHF, à payer sur place", $this->mailer->sent[0]['text']);
        self::assertSame(1, $this->rowCount('email_delivery', "appointmentId = 'a'"));
    }

    /** Le serveur s'est arrêté pendant le dernier essai : le message ne reste pas « En attente ». */
    public function testGivesUpAMessageInterruptedOnItsLastAttempt(): void
    {
        $id = (string) Outbox::queue($this->pdo, 'BOOKING_CONFIRMATION', 'a@example.ch', self::MAIL);
        Sql::run($this->pdo, 'UPDATE email_delivery SET attempts = 3, updatedAt = ? WHERE id = ?', ['2026-08-16 05:50:00.000', $id]);

        // Il y a dix minutes : l'envoi est peut-être encore en cours.
        Outbox::drain($this->pdo, $this->mailer, self::config(), $this->now);
        self::assertSame(1, $this->rowCount('email_delivery', "status = 'PENDING'"));

        self::assertSame(['sent' => 0, 'failed' => 1, 'deferred' => 0], Outbox::drain($this->pdo, $this->mailer, self::config(), $this->now->modify('+6 minutes')));
        self::assertSame(1, $this->rowCount('email_delivery', "status = 'FAILED' AND payload IS NULL AND error IS NOT NULL"));
        self::assertSame([], $this->mailer->sent);
    }

    /**
     * Le contrôle demandé par Noé : la tâche passe chaque jour à 7 h UTC (8 h en
     * hiver, 9 h en été). Quel que soit le jour, le rappel laisse presque une
     * journée pour annuler avant la limite.
     */
    public function testEveryReminderLeavesTimeToCancel(): void
    {
        $shortest = ['semaine' => PHP_INT_MAX, 'week-end' => PHP_INT_MAX];
        foreach (LocalTime::dateKeysInRange('2027-01-11', '2027-12-31') as $day) {
            foreach ([480, 510, 720, 1170] as $minute) {
                $startsAt = LocalTime::localDateMinuteToUtc($day, $minute);
                $run = new DateTimeImmutable(LocalTime::addLocalDays($day, -8) . 'T07:00:00Z');
                while (true) {
                    [$from, $until] = ScheduledMail::reminderWindow($run);
                    if ($startsAt >= $from && $startsAt < $until) {
                        break;
                    }
                    $run = $run->modify('+1 day');
                    self::assertLessThan($startsAt, $run, "Aucun rappel pour {$day}");
                }
                $kind = in_array(LocalTime::localDayOfWeek($day), [0, 6], true) ? 'week-end' : 'semaine';
                $shortest[$kind] = min($shortest[$kind], LocalTime::customerChangeDeadline($startsAt)->getTimestamp() - $run->getTimestamp());
            }
        }

        self::assertSame(['semaine' => 23.0, 'week-end' => 15.0], array_map(static fn (int $seconds): float => $seconds / 3600, $shortest));
    }

    public function testRemindsTwoWorkingDaysAheadButNotRightAfterBooking(): void
    {
        $person = ['customerEmail' => 'a@example.ch'];
        $this->appointment('lundi', '2026-08-17 06:00:00', '2026-08-17 06:30:00', $person);
        $this->appointment('mardi', '2026-08-18 06:00:00', '2026-08-18 06:30:00', $person);
        $this->appointment('nouveau', '2026-08-17 08:00:00', '2026-08-17 08:30:00', $person + ['createdAt' => '2026-08-12 09:00:00']);
        $reminded = function (string $now): array {
            ScheduledMail::queueReminders($this->pdo, self::config(), new DateTimeImmutable($now));

            return array_column(Sql::rows($this->pdo, 'SELECT appointmentId FROM email_delivery ORDER BY appointmentId'), 'appointmentId');
        };

        self::assertSame([], $reminded('2026-08-12T07:00:00.000Z'));
        // Jeudi : le lundi, sauf celui pris il y a moins de 24 heures.
        self::assertSame(['lundi'], $reminded('2026-08-13T07:00:00.000Z'));
        self::assertSame(['lundi', 'mardi', 'nouveau'], $reminded('2026-08-14T07:00:00.000Z'));
    }

    /** Jeudi le rappel, dimanche « À demain » ; lundi matin, plus rien. */
    public function testASecondReminderLeavesTheDayBefore(): void
    {
        $this->appointment('lundi', '2026-08-17 12:00:00', '2026-08-17 12:30:00', ['customerEmail' => 'a@example.ch']);
        foreach (['13', '14', '15', '16', '17'] as $day) {
            $now = new DateTimeImmutable("2026-08-{$day}T07:00:00.000Z");
            ScheduledMail::queueReminders($this->pdo, self::config(), $now);
            Outbox::drain($this->pdo, $this->mailer, self::config(), $now);
        }

        self::assertSame(['Rappel : rendez-vous lundi 17 août à 14:00', 'À demain, 14:00'], array_column($this->mailer->sent, 'subject'));
        // Le délai est passé : on appelle.
        self::assertStringContainsString('Appeler Arzu', $this->mailer->sent[1]['text']);
    }

    /** Pris le vendredi pour le lundi : la veille suffit, le jour même ne répète rien. */
    public function testOnlyTheSecondReminderWhenTheFirstNeverLeft(): void
    {
        $this->appointment('lundi', '2026-08-17 12:00:00', '2026-08-17 12:30:00', ['customerEmail' => 'a@example.ch', 'createdAt' => '2026-08-14 10:00:00']);
        foreach (['15', '16', '17'] as $day) {
            ScheduledMail::queueReminders($this->pdo, self::config(), new DateTimeImmutable("2026-08-{$day}T07:00:00.000Z"));
        }

        self::assertSame([['kind' => 'EVE_REMINDER']], Sql::rows($this->pdo, 'SELECT kind FROM email_delivery'));
    }

    public function testNeverSaysTomorrowOnTheDayItself(): void
    {
        $this->appointment('lundi', '2026-08-17 12:00:00', '2026-08-17 12:30:00', ['customerEmail' => 'a@example.ch']);
        ScheduledMail::queueReminders($this->pdo, self::config(), $this->now);

        Outbox::drain($this->pdo, $this->mailer, self::config(), new DateTimeImmutable('2026-08-17T05:00:00.000Z'));

        self::assertSame([], $this->mailer->sent);
        self::assertSame(1, $this->rowCount('email_delivery', "kind = 'EVE_REMINDER' AND status = 'SKIPPED'"));
    }

    public function testRespectsTheChoiceNotToBeReminded(): void
    {
        $this->customer('cus', 'a@example.ch');
        $this->pdo->exec('UPDATE customer SET remindersEnabled = 0');
        $this->appointment('demain', '2026-08-17 12:00:00', '2026-08-17 12:30:00', ['customerId' => 'cus', 'customerEmail' => 'a@example.ch']);
        $this->appointment('mardi', '2026-08-18 12:00:00', '2026-08-18 12:30:00', ['customerId' => 'cus', 'customerEmail' => 'a@example.ch']);

        self::assertSame(['queued' => 0, 'skipped' => 0, 'withoutEmail' => 0], ScheduledMail::queueReminders($this->pdo, self::config(), $this->now));
    }

    public function testACancellationRemovesTheEventAndAPartialOneUpdatesIt(): void
    {
        $this->visit('v1', ['a' => ['2026-08-24 06:00:00.000', '2026-08-24 06:30:00.000'], 'b' => ['2026-08-24 06:30:00.000', '2026-08-24 07:00:00.000']]);
        $pdo = $this->pdo;
        $notifier = new MailNotifier(static fn () => $pdo, self::config(), new FixedClock($this->now));
        [$first, $second] = array_map(fn (string $id): Appointment => Appointment::find($this->pdo, $id) ?? self::fail(), ['a', 'b']);

        $file = $notifier->buildCancelled([$first, $second], [])['attachments'][0] ?? self::fail();
        self::assertSame(['annulation.ics', 'text/calendar; charset=utf-8; method=CANCEL'], [$file['filename'], $file['contentType']]);
        foreach (['METHOD:CANCEL', 'STATUS:CANCELLED', 'UID:v1@arbeaute-bulle.ch', 'ORGANIZER:mailto:', 'SEQUENCE:'] as $line) {
            self::assertStringContainsString("\r\n{$line}", $file['content']);
        }
        self::assertStringNotContainsString('CONFIRMED', $file['content']);

        $file = $notifier->buildCancelled([$first], [$second])['attachments'][0] ?? self::fail();
        foreach (['METHOD:PUBLISH', 'STATUS:CONFIRMED', 'UID:v1@arbeaute-bulle.ch', 'DTSTART:20260824T063000Z'] as $line) {
            self::assertStringContainsString($line, $file['content']);
        }
    }

    public function testTheMessageOpensTheConsentFormOfTheService(): void
    {
        $this->pdo->exec("UPDATE service SET consentFormUrl = '/media/uploads/consent/laser.pdf'");
        $this->appointment('rdv', '2026-08-24 06:00:00', '2026-08-24 06:30:00', ['customerEmail' => 'a@example.ch']);
        $pdo = $this->pdo;
        $notifier = new MailNotifier(static fn () => $pdo, self::config(), new FixedClock($this->now));
        $appointment = Appointment::find($this->pdo, 'rdv') ?? self::fail();

        foreach ([$notifier->buildForAppointment($appointment, 'BOOKING_CONFIRMATION')['mail'], $notifier->buildReminder([$appointment], null, true)] as $mail) {
            self::assertStringContainsString('Ouvrir le formulaire : ' . self::config()->siteOrigin . '/media/uploads/consent/laser.pdf', $mail['text']);
            self::assertStringContainsString('Sans lui, le soin ne peut pas commencer.', $mail['text']);
        }
        self::assertStringNotContainsString('formulaire', $notifier->buildForAppointment($appointment, 'BOOKING_CANCELLED')['mail']['text']);
    }

    public function testALoginCodeGoesFirstAndIsNotSentLate(): void
    {
        Outbox::queue($this->pdo, 'BOOKING_CONFIRMATION', 'a@example.ch', self::MAIL);
        Outbox::queue($this->pdo, 'LOGIN_CODE', 'b@example.ch', self::MAIL);
        Outbox::queue($this->pdo, 'LOGIN_CODE', 'tard@example.ch', self::MAIL);
        $this->pdo->exec("UPDATE email_delivery SET createdAt = '2026-08-16 05:59:00'");
        $this->pdo->exec("UPDATE email_delivery SET createdAt = '2026-08-16 05:44:00' WHERE recipient = 'tard@example.ch'");

        Outbox::drain($this->pdo, $this->mailer, self::config(), $this->now);

        self::assertSame(['b@example.ch', 'a@example.ch'], array_column($this->mailer->sent, 'to'));
        self::assertSame(1, $this->rowCount('email_delivery', "recipient = 'tard@example.ch' AND status = 'SKIPPED' AND payload IS NULL"));
    }

    /** Le lien ouvre l'espace : il ne part qu'à l'adresse que la personne utilise aujourd'hui. */
    public function testThePersonalLinkOnlyGoesToTheCurrentAddress(): void
    {
        $this->customer('cus', 'a@example.ch');
        $this->appointment('rdv', '2026-08-17 06:00:00', '2026-08-17 06:30:00', ['customerId' => 'cus', 'customerEmail' => 'a@example.ch']);
        $pdo = $this->pdo;
        $secret = str_repeat('s', 32);
        $notifier = new MailNotifier(static fn () => $pdo, new Config('test', 'https://site.test', 'test', customerSessionSecret: $secret, mailHost: 'smtp.test'), new FixedClock($this->now));
        $text = function () use ($notifier): string {
            $appointment = Appointment::find($this->pdo, 'rdv');
            self::assertNotNull($appointment);

            return $notifier->buildForAppointment($appointment, 'BOOKING_CONFIRMATION')['mail']['text'];
        };

        self::assertStringContainsString('Déplacer ou annuler : https://site.test/mes-rendez-vous/connexion?jeton=', $text());
        self::assertStringNotContainsString('a%40example.ch', $text());

        $this->pdo->exec("UPDATE customer SET email = 'nouvelle@example.ch', emailNormalized = 'nouvelle@example.ch'");
        self::assertStringContainsString("Déplacer ou annuler : https://site.test/mes-rendez-vous\n", $text());
    }

    /** Dimanche 16 août : la visite de la veille, une fois, sans trier personne. */
    public function testAsksForAReviewOnceTheDayAfter(): void
    {
        foreach (['venue', 'ancienne', 'absente', 'refus', 'aujourdhui'] as $id) {
            $this->customer($id, "{$id}@example.ch");
        }
        $this->pdo->exec("UPDATE customer SET remindersEnabled = 0 WHERE id = 'refus'");
        $yesterday = ['2026-08-15 08:00:00', '2026-08-15 09:00:00'];
        $this->appointment('v1', ...$yesterday, overrides: ['customerId' => 'venue', 'allowsOverlap' => 1]);
        $this->appointment('v2', '2026-08-15 09:00:00', '2026-08-15 10:00:00', ['customerId' => 'venue']);
        $this->appointment('a1', '2026-08-01 08:00:00', '2026-08-01 09:00:00', ['customerId' => 'ancienne']);
        $this->appointment('n1', ...$yesterday, overrides: ['customerId' => 'absente', 'status' => 'NO_SHOW']);
        $this->appointment('r1', ...$yesterday, overrides: ['customerId' => 'refus', 'allowsOverlap' => 1]);
        $this->appointment('j1', '2026-08-16 04:00:00', '2026-08-16 05:00:00', ['customerId' => 'aujourdhui']);

        self::assertSame(1, ScheduledMail::queueReviewRequests($this->pdo, self::config(), $this->now));
        self::assertSame('venue@example.ch', Sql::scalar($this->pdo, "SELECT recipient FROM email_delivery WHERE kind = 'REVIEW_REQUEST'"));
        self::assertSame(0, ScheduledMail::queueReviewRequests($this->pdo, self::config(), $this->now));
        // Le lendemain, c'est au tour de la personne venue aujourd'hui, et d'elle seule.
        self::assertSame(1, ScheduledMail::queueReviewRequests($this->pdo, self::config(), $this->now->modify('+1 day')));

        Outbox::drain($this->pdo, $this->mailer, self::config(), $this->now);
        self::assertStringContainsString('writereview', $this->mailer->sent[0]['text']);
    }
}
