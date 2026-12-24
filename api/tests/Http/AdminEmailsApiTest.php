<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Http;

use Arbeaute\Database\Sql;

/** « E-mails envoyés », renvoi d'un échec, et messages d'un rendez-vous. */
final class AdminEmailsApiTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo->exec('DELETE FROM email_delivery');
        $this->bookableInstitute();
        $this->appointment('rdv', '2026-08-10 06:00:00.000', '2026-08-10 06:30:00.000', ['customerEmail' => 'lea@example.ch', 'customerFirstName' => 'Léa']);
        $this->insert('email_delivery', ['id' => 'parti', 'kind' => 'BOOKING_CONFIRMATION', 'status' => 'SENT', 'recipient' => 'lea@example.ch', 'subject' => 'Rendez-vous confirmé', 'appointmentId' => 'rdv', 'sentAt' => '2026-08-09 00:00:00.000', 'createdAt' => '2026-08-08 10:00:00.000']);
        $this->insert('email_delivery', ['id' => 'echec', 'kind' => 'BOOKING_RESCHEDULED', 'status' => 'FAILED', 'recipient' => 'lea@example.ch', 'subject' => 'Rendez-vous déplacé', 'appointmentId' => 'rdv', 'error' => 'SMTP Error: Could not authenticate.', 'attempts' => 3, 'createdAt' => '2026-08-08 11:00:00.000']);
        $this->insert('email_delivery', ['id' => 'rappel', 'kind' => 'APPOINTMENT_REMINDER', 'status' => 'FAILED', 'recipient' => 'lea@example.ch', 'subject' => 'Rappel', 'appointmentId' => 'rdv', 'createdAt' => '2026-08-08 12:00:00.000']);
        self::assertSame(204, $this->call('POST', '/api/admin/session', ['password' => 'mot-de-passe-de-test'])->getStatusCode());
    }

    public function testListsDeliveriesWithTodaysUsage(): void
    {
        $overview = self::json($this->call('GET', '/api/admin/emails'));
        self::assertSame(['rappel', 'echec', 'parti'], array_column(self::arrayAt($overview, 'deliveries'), 'id'));
        self::assertSame([2, 1, 100, false], [self::at($overview, 'failedCount'), self::at($overview, 'usage.sentToday'), self::at($overview, 'usage.dailyLimit'), self::at($overview, 'emailsEnabled')]);
        self::assertSame(['rappel', 'echec', 'parti'], array_column(self::arrayAt(self::json($this->call('GET', '/api/admin/appointments/rdv')), 'emailDeliveries'), 'id'));
    }

    public function testResendsOnlyBookingMessagesRebuiltFromTheAppointment(): void
    {
        self::assertStringContainsString('pas configuré', self::str(self::json($this->call('POST', '/api/admin/emails/echec/resend')), 'message'));

        $this->mailHost = 'smtp.test';
        self::assertSame(409, $this->call('POST', '/api/admin/emails/rappel/resend')->getStatusCode());
        self::assertSame('Cet e-mail est déjà parti.', self::at(self::json($this->call('POST', '/api/admin/emails/parti/resend')), 'message'));

        self::assertSame('L’e-mail est reparti.', self::at(self::json($this->call('POST', '/api/admin/emails/echec/resend')), 'message'));
        self::assertCount(1, $this->mailer->sent);
        self::assertStringStartsWith('Rendez-vous déplacé : lundi 10 août à 08:00', $this->mailer->sent[0]['subject']);
        self::assertStringContainsString('Bonjour Léa', $this->mailer->sent[0]['text']);
        // L'échec reste dans l'historique ; le nouvel envoi s'y ajoute.
        self::assertSame(2, $this->rowCount('email_delivery', "kind = 'BOOKING_RESCHEDULED'"));

        $this->mailer->failure = 'SMTP connect() failed.';
        $this->insert('email_delivery', ['id' => 'echec2', 'kind' => 'BOOKING_RESCHEDULED', 'status' => 'FAILED', 'recipient' => 'lea@example.ch', 'subject' => 'x', 'appointmentId' => 'rdv']);
        $retry = $this->call('POST', '/api/admin/emails/echec2/resend');
        // Premier échec d'un envoi : il sera retenté par le cron.
        self::assertSame('L’e-mail attend son tour : il partira dans quelques minutes.', self::at(self::json($retry), 'message'));
        self::assertSame('SMTP connect() failed.', Sql::scalar($this->pdo, "SELECT error FROM email_delivery WHERE kind = 'BOOKING_RESCHEDULED' AND status = 'PENDING'"));
    }

    public function testFiltersAndSearchesTheDeliveries(): void
    {
        $this->pdo->exec('DELETE FROM email_delivery');
        $this->insert('customer', ['id' => 'cus', 'firstName' => 'Léa', 'lastName' => 'Müller', 'email' => 'nouvelle@example.ch', 'emailNormalized' => 'nouvelle@example.ch', 'phone' => '1', 'phoneNormalized' => '1', 'searchName' => 'lea muller']);
        $this->customer('partie', 'partie@example.ch');
        $this->pdo->exec("UPDATE customer SET anonymizedAt = '2026-08-01 00:00:00.000' WHERE id = 'partie'");
        foreach ([
            ['a', 'BOOKING_CONFIRMATION', 'SENT', 'cus'],
            ['b', 'BOOKING_RESCHEDULED', 'FAILED', 'cus'],
            ['c', 'BOOKING_CANCELLED', 'PENDING', null],
            ['d', 'APPOINTMENT_REMINDER', 'SKIPPED', 'partie'],
            ['e', 'LATE_REQUEST_DECLINED', 'SENT', null],
            ['f', 'WEEKLY_DIGEST', 'SENT', null],
        ] as $index => [$id, $kind, $status, $customerId]) {
            $this->insert('email_delivery', ['id' => $id, 'kind' => $kind, 'status' => $status, 'recipient' => $id === 'f' ? 'arzu@example.ch' : 'ancienne@example.ch', 'subject' => "Objet {$id}", 'customerId' => $customerId, 'createdAt' => "2026-08-08 1{$index}:00:00.000"]);
        }
        $page = fn (string $query): array => self::json($this->call('GET', "/api/admin/emails{$query}"));
        $ids = static fn (array $body): string => implode('', array_map(static fn (mixed $row): string => self::str($row, 'id'), self::arrayAt($body, 'deliveries')));

        foreach ([
            '' => 'fedcba', '?filter=inconnu' => 'fedcba', '?filter=failed' => 'b', '?filter=waiting' => 'c', '?filter=confirmations' => 'a',
            '?filter=changes' => 'cb', '?filter=reminders' => 'd', '?filter=requests' => 'e', '?filter=institute' => 'f',
            '?q=muller' => 'ba', '?q=M%C3%BCller' => 'ba', '?q=arzu%40' => 'f', '?filter=failed&q=lea' => 'b', '?q=%25' => '', '?q=_' => '', '?customer=cus' => 'ba',
        ] as $query => $expected) {
            self::assertSame($expected, $ids($page($query)), $query);
        }

        $all = $page('?customer=cus&q=ancienne');
        self::assertSame(['id' => 'cus', 'name' => 'Léa Müller'], self::at($all, 'customer'));
        self::assertSame(['all', 'ancienne', 2, 1, 1], [self::at($all, 'filter'), self::at($all, 'q'), self::at($all, 'totalCount'), self::at($all, 'page'), self::at($all, 'totalPages')]);
        // L'adresse d'alors, et la personne d'aujourd'hui.
        self::assertSame(['Objet b', 'ancienne@example.ch', ['id' => 'cus', 'name' => 'Léa Müller'], false, false], [self::at($all, 'deliveries.0.subject'), self::at($all, 'deliveries.0.recipient'), self::at($all, 'deliveries.0.customer'), self::at($all, 'deliveries.0.forInstitute'), self::at($all, 'deliveries.0.resent')]);
        self::assertNull(self::at($page('?filter=reminders'), 'deliveries.0.customer'));
        self::assertSame([null, true], [self::at($page('?filter=institute'), 'deliveries.0.customer'), self::at($page('?filter=institute'), 'deliveries.0.forInstitute')]);
        self::assertSame(['b', 'a'], array_column(self::arrayAt(self::json($this->call('GET', '/api/admin/customers/cus')), 'emails'), 'id'));
    }

    public function testPagesThroughEveryDelivery(): void
    {
        foreach (range(1, 23) as $index) {
            $this->insert('email_delivery', ['id' => sprintf('n%02d', $index), 'kind' => 'BOOKING_CONFIRMATION', 'status' => 'SENT', 'recipient' => 'x@example.ch', 'subject' => 'x', 'createdAt' => '2026-08-07 10:00:00.000']);
        }
        self::assertCount(25, self::arrayAt(self::json($this->call('GET', '/api/admin/emails')), 'deliveries'));
        $last = self::json($this->call('GET', '/api/admin/emails?page=99'));
        self::assertSame([2, 2, ['n01']], [self::at($last, 'page'), self::at($last, 'totalPages'), array_column(self::arrayAt($last, 'deliveries'), 'id')]);
    }

    public function testAResendReplacesTheFailureAndLeavesATrace(): void
    {
        $this->mailHost = 'smtp.test';
        self::assertSame(2, self::at(self::json($this->call('GET', '/api/admin/emails')), 'failedCount'));
        $this->mailer->failure = 'SMTP connect() failed.';
        self::assertSame(200, $this->call('POST', '/api/admin/emails/echec/resend')->getStatusCode());

        $twice = $this->call('POST', '/api/admin/emails/echec/resend');
        self::assertSame([409, 'Cet e-mail a déjà été renvoyé.'], [$twice->getStatusCode(), self::at(self::json($twice), 'message')]);
        self::assertSame(1, $this->rowCount('email_delivery', "resendOfId = 'echec'"));
        $list = self::json($this->call('GET', '/api/admin/emails'));
        self::assertSame(1, self::at($list, 'failedCount'));
        self::assertSame(['echec'], array_column(array_filter(self::arrayAt($list, 'deliveries'), static fn (mixed $row): bool => self::at($row, 'resent') === true), 'id'));

        // Abandonné à son tour, c'est le nouvel envoi qui compte et qu'on renvoie.
        $this->pdo->exec("UPDATE email_delivery SET id = 'nouveau', status = 'FAILED' WHERE resendOfId = 'echec'");
        self::assertSame(['nouveau', 'rappel'], array_column(self::arrayAt(self::json($this->call('GET', '/api/admin/emails?filter=failed')), 'deliveries'), 'id'));
        $this->mailer->failure = null;
        self::assertSame('L’e-mail est reparti.', self::at(self::json($this->call('POST', '/api/admin/emails/nouveau/resend')), 'message'));

        $events = Sql::rows($this->pdo, "SELECT entityType, entityId, entityLabel, changes FROM audit_event WHERE action = 'EMAIL_RESENT'");
        self::assertCount(2, $events);
        self::assertSame(['APPOINTMENT', 'rdv', 'Soin'], [$events[0]['entityType'], $events[0]['entityId'], $events[0]['entityLabel']]);
        self::assertSame(['startsAt' => '2026-08-10T06:00:00.000Z', 'emailKind' => 'BOOKING_RESCHEDULED'], self::at(json_decode(self::str($events[0], 'changes'), true), 'after'));
        self::assertStringNotContainsString('@', self::str($events[0], 'changes'));
    }

    public function testNeverResendsWhatIsWaitingOrWasSetAside(): void
    {
        $this->mailHost = 'smtp.test';
        foreach (['PENDING', 'SKIPPED'] as $status) {
            $this->pdo->exec("UPDATE email_delivery SET status = '{$status}' WHERE id = 'echec'");
            $refused = $this->call('POST', '/api/admin/emails/echec/resend');
            self::assertSame([409, 'Ce message n’est plus à renvoyer.'], [$refused->getStatusCode(), self::at(self::json($refused), 'message')]);
        }
        self::assertSame(3, $this->rowCount('email_delivery'));
        self::assertSame(0, $this->rowCount('audit_event', "action = 'EMAIL_RESENT'"));
    }

    public function testResendsTheWholeBooking(): void
    {
        $this->mailHost = 'smtp.test';
        $group = ['customerEmail' => 'lea@example.ch', 'bookingId' => 'bk'];
        $this->appointment('a', '2026-08-17 06:00:00.000', '2026-08-17 06:30:00.000', $group + ['visitId' => 'v1']);
        $this->appointment('b', '2026-08-17 06:30:00.000', '2026-08-17 07:00:00.000', $group + ['visitId' => 'v1']);
        $this->appointment('c', '2026-08-24 06:00:00.000', '2026-08-24 06:30:00.000', $group);
        $this->insert('email_delivery', ['id' => 'resa', 'kind' => 'BOOKING_CONFIRMATION', 'status' => 'FAILED', 'recipient' => 'lea@example.ch', 'subject' => 'x', 'appointmentId' => 'a']);

        $this->call('POST', '/api/admin/emails/resa/resend');
        self::assertStringStartsWith('2 rendez-vous confirmés, dès le lundi 17 août', $this->mailer->sent[0]['subject']);
        self::assertStringContainsString('Lundi 24 août 2026 à 08:00', $this->mailer->sent[0]['text']);

        $this->pdo->exec("UPDATE appointment SET status = 'CANCELLED', cancelledAt = '2026-08-09 00:00:00.000' WHERE id = 'c'");
        $this->insert('email_delivery', ['id' => 'resa2', 'kind' => 'BOOKING_CONFIRMATION', 'status' => 'FAILED', 'recipient' => 'lea@example.ch', 'subject' => 'x', 'appointmentId' => 'a']);
        $this->call('POST', '/api/admin/emails/resa2/resend');
        self::assertStringStartsWith('Rendez-vous confirmé : lundi 17 août à 08:00', $this->mailer->sent[1]['subject']);
        self::assertStringNotContainsString('24 août', $this->mailer->sent[1]['text']);
    }

    public function testResendsOnlyTheServicesCancelledTogether(): void
    {
        $this->mailHost = 'smtp.test';
        $visit = ['customerEmail' => 'lea@example.ch', 'visitId' => 'v1'];
        $gone = $visit + ['status' => 'CANCELLED', 'cancelledAt' => '2026-08-09 00:00:00.000'];
        $this->appointment('a', '2026-08-17 06:00:00.000', '2026-08-17 06:30:00.000', $gone);
        $this->appointment('b', '2026-08-17 06:30:00.000', '2026-08-17 07:00:00.000', $gone);
        $this->appointment('avant', '2026-08-17 07:00:00.000', '2026-08-17 07:30:00.000', ['cancelledAt' => '2026-08-08 00:00:00.000'] + $gone);
        $this->appointment('garde', '2026-08-17 07:30:00.000', '2026-08-17 08:00:00.000', $visit);
        $this->insert('email_delivery', ['id' => 'annule', 'kind' => 'BOOKING_CANCELLED', 'status' => 'FAILED', 'recipient' => 'lea@example.ch', 'subject' => 'x', 'appointmentId' => 'a']);

        $this->call('POST', '/api/admin/emails/annule/resend');
        $text = $this->mailer->sent[0]['text'];
        self::assertStringContainsString('08:00 Visage — Soin', $text);
        self::assertStringContainsString('08:30 Visage — Soin', $text);
        self::assertStringNotContainsString('09:00', $text);
        self::assertSame('Soins annulés : lundi 17 août à 08:00', $this->mailer->sent[0]['subject']);
        self::assertMatchesRegularExpression('/Vos soins sont annulés\\.\\s+Vous gardez : .+ à 09:30\\./u', $text);
    }
}
