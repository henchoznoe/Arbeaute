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
        $retry = $this->call('POST', '/api/admin/emails/echec/resend');
        // Premier échec d'un envoi : il sera retenté par le cron.
        self::assertSame('L’e-mail attend son tour : il partira dans quelques minutes.', self::at(self::json($retry), 'message'));
        self::assertSame('SMTP connect() failed.', Sql::scalar($this->pdo, "SELECT error FROM email_delivery WHERE kind = 'BOOKING_RESCHEDULED' AND status = 'PENDING'"));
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
        $this->call('POST', '/api/admin/emails/resa/resend');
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
