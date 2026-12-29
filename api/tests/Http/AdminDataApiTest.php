<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Http;

use Arbeaute\Database\Sql;

/** Fil d'activité, téléchargements CSV et effacement des coordonnées. */
final class AdminDataApiTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->bookableInstitute();
        self::assertSame(204, $this->call('POST', '/api/admin/session', self::credentials())->getStatusCode());
        // Les connexions ont leurs propres tests ; ici, elles fausseraient les comptes.
        $this->pdo->exec('DELETE FROM admin_sign_in');
    }

    public function testAReservationShowsOnceWithItsCustomerAndTime(): void
    {
        self::assertTrue(self::at(self::json($this->call('POST', '/api/bookings', self::bookingBody())), 'ok'));
        $this->call('POST', '/api/admin/weekly-availability', ['dayOfWeek' => 2, 'startTime' => '09:00', 'endTime' => '12:00']);

        $all = self::json($this->call('GET', '/api/admin/activity'));
        // Journal et activité de la réservation forment une seule ligne, à côté
        // de la fiche cliente créée et des horaires.
        self::assertSame(3, self::at($all, 'totalCount'));
        $booking = array_values(array_filter(self::arrayAt($all, 'rows'), static fn (mixed $row): bool => is_array($row) && is_array($row['activity'] ?? null)))[0] ?? [];
        self::assertSame(['CREATED', 'Léa Müller', '2026-08-10T06:00:00.000Z'], [self::at($booking, 'activity.type'), self::at($booking, 'activity.name'), self::at($booking, 'activity.startsAt')]);
        self::assertSame('APPOINTMENT', self::at($booking, 'event.entityType'));
        self::assertSame('Léa Müller', self::at($booking, 'appointment.name'));
        self::assertSame('Visage', self::at($booking, 'appointment.categoryName'));

        $settings = self::json($this->call('GET', '/api/admin/activity?topic=settings'));
        self::assertSame([1, 'settings'], [self::at($settings, 'totalCount'), self::at($settings, 'topic')]);
        self::assertSame('all', self::at(self::json($this->call('GET', '/api/admin/activity?topic=inconnu&page=99')), 'topic'));
    }

    public function testPairsLegacyRowsWithoutLinkByTimeAndAppointment(): void
    {
        $this->appointment('rdv', '2026-08-10 06:00:00.000', '2026-08-10 06:30:00.000');
        $this->insert('appointment_activity', ['id' => 'act', 'type' => 'CREATED', 'appointmentId' => 'rdv', 'customerLastNameSnapshot' => 'Dupont', 'serviceNameSnapshot' => 'Soin', 'appointmentStartsAt' => '2026-08-10 06:00:00.000', 'createdAt' => '2026-08-01 10:00:00.000']);
        // Importé de PostgreSQL, sans `activityId` : 300 ms plus tard, mêmes heures.
        $this->pdo->exec("INSERT INTO audit_event (id, actorType, actorId, entityType, entityId, action, changes, createdAt) VALUES
            ('aud', 'CUSTOMER', 'cus', 'APPOINTMENT', 'rdv', 'CREATED', '{\"before\":{},\"after\":{\"startsAt\":\"2026-08-10T06:00:00.000Z\"}}', '2026-08-01 10:00:00.300')");
        // Une activité sans journal reste une ligne à part.
        $this->insert('appointment_activity', ['id' => 'seule', 'type' => 'CANCELLED', 'appointmentId' => 'rdv', 'customerLastNameSnapshot' => 'Dupont', 'serviceNameSnapshot' => 'Soin', 'appointmentStartsAt' => '2026-08-10 06:00:00.000', 'createdAt' => '2026-08-02 10:00:00.000']);

        $rows = self::arrayAt(self::json($this->call('GET', '/api/admin/activity?topic=appointments')), 'rows');
        self::assertSame(['activity:seule', 'audit:aud'], array_column($rows, 'id'));
        self::assertSame('CREATED', self::at($rows, '1.activity.type'));
        self::assertSame('2026-08-01T10:00:00.300Z', self::at($rows, '1.createdAt'));
    }

    /** @return array<mixed> */
    private function history(string $query): array
    {
        return self::json($this->call('GET', "/api/admin/activity?{$query}"));
    }

    /** @return list<string> */
    private function historyIds(string $query): array
    {
        return array_map(static fn (mixed $row): string => self::str($row, 'id'), array_values(self::arrayAt($this->history($query), 'rows')));
    }

    private function event(string $id, string $entityType, string $entityId, string $createdAt, string $actorType = 'ADMIN'): void
    {
        $this->insert('audit_event', ['id' => $id, 'actorType' => $actorType, 'actorId' => 'x', 'entityType' => $entityType, 'entityId' => $entityId, 'action' => 'UPDATED', 'createdAt' => $createdAt]);
    }

    public function testFiltersTheHistoryByAuthorPersonAndTopic(): void
    {
        $this->customer('cus', 'lea@example.ch');
        $this->insert('customer', ['id' => 'zoe', 'lastName' => 'Favre', 'email' => 'zoe@example.ch', 'emailNormalized' => 'zoe@example.ch', 'phone' => '2', 'phoneNormalized' => '2', 'searchName' => 'favre']);
        $favre = ['customerId' => 'zoe', 'customerLastName' => 'Favre', 'customerSearchName' => 'favre'];
        $this->appointment('lie', '2026-08-10 06:00:00.000', '2026-08-10 06:30:00.000', ['customerId' => 'cus']);
        $this->appointment('sans-client', '2026-08-11 06:00:00.000', '2026-08-11 06:30:00.000');
        $this->appointment('ailleurs', '2026-08-12 06:00:00.000', '2026-08-12 06:30:00.000', $favre);
        $this->insert('customer_package', ['id' => 'cp', 'customerId' => 'cus', 'packageNameSnapshot' => 'Forfait', 'packagePriceCents' => 1, 'sessionCountSnapshot' => 5, 'validityMonthsSnapshot' => 12, 'installmentCount' => 1]);
        $this->insert('appointment_request', ['id' => 'dem', 'serviceId' => 'svc', 'customerId' => 'cus', 'requestedStartsAt' => '2026-08-10 08:00:00.000', 'serviceNameSnapshot' => 'Soin', 'servicePriceCents' => 1, 'serviceDurationMinutes' => 30]);
        foreach ([['APPOINTMENT', 'lie'], ['APPOINTMENT', 'sans-client'], ['APPOINTMENT', 'ailleurs'], ['CUSTOMER_PACKAGE', 'cp'], ['APPOINTMENT_REQUEST', 'dem'], ['CUSTOMER', 'cus'], ['CUSTOMER', 'zoe'], ['BOOKING_SETTINGS', 'default']] as $index => [$type, $id]) {
            $this->event("{$type}-{$id}", $type, $id, sprintf('2026-08-%02d 10:00:00.000', $index + 1), $id === 'dem' ? 'CUSTOMER' : 'ADMIN');
        }
        // Une réservation du site sans journal.
        $this->insert('appointment_activity', ['id' => 'seule', 'type' => 'CANCELLED', 'appointmentId' => 'ailleurs', 'customerLastNameSnapshot' => 'Favre', 'serviceNameSnapshot' => 'Soin', 'appointmentStartsAt' => '2026-08-12 06:00:00.000', 'createdAt' => '2026-07-01 10:00:00.000']);

        self::assertSame(['audit:APPOINTMENT_REQUEST-dem', 'activity:seule'], $this->historyIds('actor=site'));
        $dupont = ['audit:CUSTOMER-cus', 'audit:APPOINTMENT_REQUEST-dem', 'audit:CUSTOMER_PACKAGE-cp', 'audit:APPOINTMENT-sans-client', 'audit:APPOINTMENT-lie'];
        self::assertSame($dupont, $this->historyIds('q=dupont'));
        self::assertSame(array_values(array_diff($dupont, ['audit:APPOINTMENT-sans-client'])), $this->historyIds('q=lea%40example.ch'));
        self::assertSame(['audit:CUSTOMER-zoe', 'audit:APPOINTMENT-ailleurs', 'activity:seule'], $this->historyIds('q=Favre'));
        self::assertSame([], $this->historyIds('q=%25'));
        self::assertSame(['audit:CUSTOMER_PACKAGE-cp'], $this->historyIds('topic=packages&q=dupont'));
        $kept = $this->history('topic=packages&actor=inconnu&q=dupont&page=99');
        self::assertSame(['packages', 'all', 'dupont', 1, 1], [self::at($kept, 'topic'), self::at($kept, 'actor'), self::at($kept, 'q'), self::at($kept, 'page'), self::at($kept, 'totalCount')]);
    }

    /** Le 25 octobre 2026 dure 25 heures à Bulle. */
    public function testFiltersTheHistoryByLocalDaysBoundsIncluded(): void
    {
        foreach (['avant' => '24 21:30', 'debut' => '24 22:30', 'fin' => '25 22:30', 'apres' => '25 23:30'] as $id => $moment) {
            $this->event($id, 'BOOKING_SETTINGS', 'default', "2026-10-{$moment}:00.000");
        }

        self::assertSame(['audit:fin', 'audit:debut'], $this->historyIds('from=2026-10-25&to=2026-10-25'));
        self::assertSame(['audit:apres', 'audit:fin', 'audit:debut'], $this->historyIds('from=2026-10-25'));
        self::assertSame(['audit:avant'], $this->historyIds('to=2026-10-24'));
        foreach (['from=2026-10-26&to=2026-10-25', 'from=hier'] as $query) {
            $ignored = $this->history($query);
            self::assertSame([4, null, null], [self::at($ignored, 'totalCount'), self::at($ignored, 'from'), self::at($ignored, 'to')]);
        }
    }

    public function testNeverSplitsAVisitBetweenTwoPages(): void
    {
        $shared = ['visitId' => 'v', 'serviceDurationMinutes' => 30];
        $this->appointment('a', '2026-08-10 06:00:00.000', '2026-08-10 06:30:00.000', $shared);
        $this->appointment('b', '2026-08-10 06:30:00.000', '2026-08-10 07:00:00.000', $shared);
        self::assertSame(200, $this->call('POST', '/api/admin/appointments/a/cancel', ['scope' => 'visit'])->getStatusCode());
        foreach (range(1, 19) as $index) {
            $this->event(sprintf('n%02d', $index), 'BOOKING_SETTINGS', 'default', '2099-01-01 10:00:00.000');
        }

        $first = $this->history('');
        self::assertSame([20, 1], [self::at($first, 'totalCount'), self::at($first, 'totalPages')]);
        self::assertCount(2, self::arrayAt($first, 'rows.19.group'));
        self::assertSame([], self::at($first, 'rows.0.group'));
    }

    public function testKeepsATraceOfEachDownload(): void
    {
        foreach (['appointments?year=2026', 'appointments', 'customers', 'catalog', 'packages', 'package-sessions', 'appointments?year=2099', 'inconnu'] as $path) {
            $this->call('GET', "/api/admin/exports/{$path}");
        }
        $this->cookies = [];
        $this->call('GET', '/api/admin/exports/customers');

        self::assertSame(
            ['Clients', 'Forfaits', 'Prestations', 'Rendez-vous', 'Rendez-vous 2026', 'Séances de forfaits'],
            array_column(Sql::rows($this->pdo, "SELECT entityLabel FROM audit_event WHERE entityType = 'EXPORT' AND action = 'DOWNLOADED' ORDER BY entityLabel"), 'entityLabel'),
        );
        $this->call('POST', '/api/admin/session', self::credentials());
        self::assertCount(6, $this->historyIds('topic=exports'));
    }

    public function testDownloadsSpreadsheetSafeCsvFiles(): void
    {
        $this->customer('cus', 'lea@example.ch');
        $this->appointment('rdv', '2026-08-10 06:00:00.000', '2026-08-10 06:30:00.000', ['customerId' => 'cus', 'customerFirstName' => '=HYPERLINK("x")', 'servicePriceCents' => 12_550, 'hasRealdeals' => 1]);

        $response = $this->call('GET', '/api/admin/exports/appointments?from=2026-08-01&to=2026-08-31');
        self::assertSame('text/csv; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertSame('attachment; filename="arbeaute-rendez-vous-2026-08-09.csv"', $response->getHeaderLine('Content-Disposition'));
        $csv = (string) $response->getBody();
        self::assertStringStartsWith("\u{FEFF}\"id\";\"statut\"", $csv);
        self::assertStringContainsString('"2026-08-10 08:00"', $csv);
        self::assertStringContainsString('"\'=HYPERLINK(""x"")"', $csv);
        self::assertStringContainsString('"125.50";"";"";"60"', $csv);

        // Le relevé annuel : sans coordonnées, sans tarif pour un bon Realdeals.
        $yearly = (string) $this->call('GET', '/api/admin/exports/appointments?year=2026')->getBody();
        self::assertStringContainsString('"tarif_chf"', $yearly);
        self::assertStringNotContainsString('lea@example.ch', $yearly);
        self::assertStringContainsString('"Visage";"Soin";"";""', $yearly);

        foreach (['customers' => 'lea@example.ch', 'catalog' => '"Soin éclat"', 'packages' => '"seances_comptees"', 'package-sessions' => '"decision_credit"'] as $type => $expected) {
            self::assertStringContainsString($expected, (string) $this->call('GET', "/api/admin/exports/{$type}")->getBody());
        }

        foreach (['appointments?year=2099' => 'periode', 'appointments?from=2026-09-01&to=2026-08-01' => 'periode', 'appointments?status=PERDU' => 'statut', 'inconnu' => 'introuvable'] as $path => $reason) {
            $refused = $this->call('GET', "/api/admin/exports/{$path}");
            self::assertSame([303, "/admin/data?export={$reason}"], [$refused->getStatusCode(), $refused->getHeaderLine('Location')]);
        }
        $this->cookies = [];
        self::assertSame('/admin/login', $this->call('GET', '/api/admin/exports/customers')->getHeaderLine('Location'));
    }

    public function testErasesTheAddressFromEmailsToo(): void
    {
        $this->customer('cus', 'lea@example.ch');
        $this->customer('autre', 'ancienne@example.ch');
        $this->appointment('rdv', '2026-08-10 06:00:00.000', '2026-08-10 06:30:00.000', ['customerId' => 'cus', 'customerEmail' => 'lea@example.ch']);
        // Une adresse que Léa a utilisée autrefois, et qu'une autre personne utilise aujourd'hui.
        $this->appointment('vieux', '2026-08-03 06:00:00.000', '2026-08-03 06:30:00.000', ['customerId' => 'cus', 'customerEmail' => 'ancienne@example.ch']);
        foreach ([
            'echec' => ['customerId' => 'cus', 'status' => 'FAILED', 'error' => 'The following recipients failed: lea@example.ch'],
            'attente' => ['customerId' => 'cus', 'status' => 'PENDING', 'kind' => 'APPOINTMENT_REMINDER', 'payload' => '{"text":"Bonjour Léa"}', 'deduplicationKey' => 'cle'],
            'sans-lien' => [],
            'sans-lien-ancien' => ['recipient' => 'ancienne@example.ch'],
            'autre' => ['customerId' => 'autre', 'recipient' => 'ancienne@example.ch'],
            // Envoyé avant un changement d'adresse que ses rendez-vous à venir ont suivi.
            'adresse-perdue' => ['recipient' => 'perdue@example.ch', 'appointmentId' => 'rdv'],
            'bilan' => ['kind' => 'WEEKLY_DIGEST'],
        ] as $id => $values) {
            $this->insert('email_delivery', $values + ['id' => $id, 'kind' => 'BOOKING_CONFIRMATION', 'status' => 'SENT', 'recipient' => 'lea@example.ch', 'subject' => 'x']);
        }

        self::assertSame(200, $this->call('POST', '/api/admin/anonymization', ['customerId' => 'cus', 'confirmation' => 'ANONYMISER 2 RENDEZ-VOUS'])->getStatusCode());

        $recipients = [];
        foreach (Sql::rows($this->pdo, 'SELECT id, recipient FROM email_delivery') as $row) {
            $recipients[self::str($row, 'id')] = $row['recipient'];
        }
        ksort($recipients);
        $erased = 'Coordonnées effacées';
        self::assertSame(['adresse-perdue' => $erased, 'attente' => $erased, 'autre' => 'ancienne@example.ch', 'bilan' => 'lea@example.ch', 'echec' => $erased, 'sans-lien' => $erased, 'sans-lien-ancien' => $erased], $recipients);
        self::assertSame(0, $this->rowCount('email_delivery', 'error IS NOT NULL'));
        self::assertSame(1, $this->rowCount('email_delivery', "id = 'attente' AND status = 'SKIPPED' AND payload IS NULL AND deduplicationKey IS NULL"));
        // Plus d'adresse où renvoyer : l'échec cesse d'alerter.
        self::assertSame(1, $this->rowCount('email_delivery', "id = 'echec' AND status = 'SKIPPED'"));
        self::assertSame(0, self::at(self::json($this->call('GET', '/api/admin/emails')), 'failedCount'));
    }

    public function testErasesACustomerOnlyWithTheExactSentence(): void
    {
        $this->customer('cus', 'lea@example.ch');
        $this->appointment('rdv', '2026-08-10 06:00:00.000', '2026-08-10 06:30:00.000', ['customerId' => 'cus', 'customerEmail' => 'lea@example.ch', 'comment' => 'Allergie']);
        $this->insert('appointment_activity', ['id' => 'act', 'type' => 'CREATED', 'appointmentId' => 'rdv', 'customerFirstNameSnapshot' => 'Léa', 'customerLastNameSnapshot' => 'Dupont', 'serviceNameSnapshot' => 'Soin', 'appointmentStartsAt' => '2026-08-10 06:00:00.000']);

        self::assertSame(400, $this->call('POST', '/api/admin/anonymization/preview', ['email' => 'pas une adresse'])->getStatusCode());
        self::assertSame(404, $this->call('POST', '/api/admin/anonymization/preview', ['email' => 'personne@example.ch'])->getStatusCode());
        $preview = self::json($this->call('POST', '/api/admin/anonymization/preview', ['email' => ' Lea@Example.ch ']));
        self::assertSame(['cus', 1, 1, 'ANONYMISER 1 RENDEZ-VOUS'], [self::at($preview, 'preview.customerId'), self::at($preview, 'preview.appointmentCount'), self::at($preview, 'preview.activityCount'), self::at($preview, 'preview.confirmation')]);

        self::assertSame(409, $this->call('POST', '/api/admin/anonymization', ['customerId' => 'cus', 'confirmation' => 'ANONYMISER 2 RENDEZ-VOUS'])->getStatusCode());
        $version = Sql::int($this->pdo, "SELECT identityVersion FROM customer WHERE id = 'cus'");
        $done = self::json($this->call('POST', '/api/admin/anonymization', ['customerId' => 'cus', 'confirmation' => 'ANONYMISER 1 RENDEZ-VOUS']));
        self::assertSame('Les coordonnées sont effacées.', self::at($done, 'message'));

        $customer = Sql::rows($this->pdo, "SELECT email, lastName, identityVersion, anonymizedAt FROM customer WHERE id = 'cus'")[0] ?? [];
        self::assertSame(['anonymized-cus@invalid.local', 'Coordonnées effacées'], [$customer['email'] ?? null, $customer['lastName'] ?? null]);
        // Le trigger expire la session ouverte de la personne.
        self::assertGreaterThan($version, $customer['identityVersion'] ?? 0);
        self::assertNull(Sql::rows($this->pdo, "SELECT comment FROM appointment WHERE id = 'rdv'")[0]['comment'] ?? null);
        self::assertSame('Coordonnées effacées', Sql::scalar($this->pdo, "SELECT customerLastNameSnapshot FROM appointment_activity WHERE id = 'act'"));
        self::assertSame(409, $this->call('POST', '/api/admin/anonymization', ['customerId' => 'cus', 'confirmation' => 'ANONYMISER 1 RENDEZ-VOUS'])->getStatusCode());
        self::assertSame(1, $this->rowCount('audit_event', "action = 'ANONYMIZED'"));
    }
}
