<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Http;

use Arbeaute\Http\Session\Sessions;

/** Connexion de l'institut, agenda, fiche d'un rendez-vous, absence et rétablissement. */
final class AdminApiTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->bookableInstitute();
    }

    private function signIn(): void
    {
        self::assertSame(204, $this->call('POST', '/api/admin/session', ['password' => 'mot-de-passe-de-test'])->getStatusCode());
    }

    public function testEveryAdminRouteNeedsTheSession(): void
    {
        foreach (['/api/admin/session', '/api/admin/agenda', '/api/admin/appointments/x'] as $path) {
            $response = $this->call('GET', $path);
            self::assertSame(401, $response->getStatusCode(), $path);
            self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        }
        self::assertSame(401, $this->call('POST', '/api/admin/appointments/x/status', ['targetStatus' => 'NO_SHOW'])->getStatusCode());
    }

    public function testSignsInWithTheExactPasswordOnly(): void
    {
        self::assertSame(401, $this->call('POST', '/api/admin/session', ['password' => ' mot-de-passe-de-test'])->getStatusCode());
        self::assertSame(401, $this->call('POST', '/api/admin/session', [])->getStatusCode());
        self::assertArrayNotHasKey(Sessions::ADMIN_COOKIE, $this->cookies);

        $this->signIn();
        $session = self::json($this->call('GET', '/api/admin/session'));
        self::assertSame('2026-08-09', self::at($session, 'today'));
        self::assertSame(0, self::at($session, 'attention.totalCount'));

        self::assertSame(204, $this->call('DELETE', '/api/admin/session')->getStatusCode());
        self::assertSame(401, $this->call('GET', '/api/admin/session')->getStatusCode());
    }

    public function testLimitsPasswordAttempts(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->call('POST', '/api/admin/session', ['password' => 'mauvais']);
        }

        self::assertSame(401, $this->call('POST', '/api/admin/session', ['password' => 'mot-de-passe-de-test'])->getStatusCode());
        self::assertSame(204, $this->call('POST', '/api/admin/session', ['password' => 'mot-de-passe-de-test'], ip: '198.51.100.7')->getStatusCode());
    }

    public function testRefusesASignInFromAnotherSite(): void
    {
        self::assertSame(403, $this->call('POST', '/api/admin/session', ['password' => 'mot-de-passe-de-test'], sameOrigin: false)->getStatusCode());
    }

    public function testReturnsTheWeekAroundTheRequestedDate(): void
    {
        $this->appointment('lundi', '2026-08-10 06:00:00', '2026-08-10 06:30:00', ['customerFirstName' => 'Léa', 'serviceNameSnapshot' => 'Soin éclat']);
        $this->appointment('annule', '2026-08-11 06:00:00', '2026-08-11 06:30:00', ['status' => 'CANCELLED']);
        $this->appointment('suivante', '2026-08-17 06:00:00', '2026-08-17 06:30:00');
        $this->insert('availability_exception', ['id' => 'ex', 'groupId' => 'g', 'type' => 'UNAVAILABLE', 'startsAt' => '2026-08-12 08:00:00', 'endsAt' => '2026-08-12 10:00:00', 'label' => 'Formation']);
        $this->pdo->exec("UPDATE agenda_settings SET visibleDays = '[0,3,1]'");
        $this->signIn();

        $agenda = self::json($this->call('GET', '/api/admin/agenda?date=2026-08-12'));

        self::assertSame('2026-08-12', self::at($agenda, 'anchor'));
        self::assertSame('2026-08-09', self::at($agenda, 'today'));
        self::assertSame([1, 3, 0], self::at($agenda, 'visibleDays'));
        self::assertSame(['lundi'], array_column(self::arrayAt($agenda, 'appointments'), 'id'));
        self::assertSame('2026-08-10T06:00:00.000Z', self::at($agenda, 'appointments.0.startsAt'));
        self::assertSame('Visage', self::at($agenda, 'appointments.0.categoryName'));
        self::assertSame('Formation', self::at($agenda, 'exceptions.0.label'));
        self::assertCount(2, self::arrayAt($agenda, 'weekly'));

        self::assertSame(self::at($agenda, 'today'), self::at(self::json($this->call('GET', '/api/admin/agenda?date=nimporte')), 'anchor'));
    }

    public function testCountsWhatIsWaitingForArzu(): void
    {
        $this->appointment('a', '2026-08-10 06:00:00', '2026-08-10 07:00:00', ['allowsOverlap' => 1]);
        $this->appointment('b', '2026-08-10 06:30:00', '2026-08-10 07:30:00');
        $this->signIn();

        $session = self::json($this->call('GET', '/api/admin/session'));
        self::assertSame(1, self::at($session, 'attention.conflictGroupCount'));
        self::assertSame(1, self::at($session, 'attention.totalCount'));
    }

    public function testMarksANoShowThenRestoresIt(): void
    {
        $this->appointment('rdv', '2026-08-10 06:00:00', '2026-08-10 06:30:00', ['customerEmail' => 'lea@example.ch']);
        $this->signIn();

        $absent = $this->call('POST', '/api/admin/appointments/rdv/status', ['targetStatus' => 'NO_SHOW']);
        self::assertSame('Le rendez-vous est marqué comme absence.', self::at(self::json($absent), 'message'));
        self::assertSame('NO_SHOW', self::at(self::json($this->call('GET', '/api/admin/appointments/rdv')), 'appointment.status'));
        self::assertSame(409, $this->call('POST', '/api/admin/appointments/rdv/status', ['targetStatus' => 'NO_SHOW'])->getStatusCode());

        $restored = self::json($this->call('POST', '/api/admin/appointments/rdv/status', ['targetStatus' => 'CONFIRMED']));
        self::assertTrue(self::at($restored, 'ok'));
        self::assertSame(2, $this->rowCount('audit_event', "entityId = 'rdv'"));
        self::assertSame(400, $this->call('POST', '/api/admin/appointments/rdv/status', ['targetStatus' => 'COMPLETED'])->getStatusCode());
    }

    public function testRefusesARestoreOverAnotherConfirmedAppointment(): void
    {
        $this->appointment('absent', '2026-08-10 06:00:00', '2026-08-10 07:00:00', ['status' => 'NO_SHOW']);
        $this->appointment('autre', '2026-08-10 06:30:00', '2026-08-10 07:30:00');
        $this->signIn();

        $response = $this->call('POST', '/api/admin/appointments/absent/status', ['targetStatus' => 'CONFIRMED']);
        self::assertSame(409, $response->getStatusCode());
        self::assertStringContainsString('se superpose', self::str(self::json($response), 'message'));
    }

    public function testNotesAnAbsenceForOneServiceOrTheWholeVisit(): void
    {
        foreach (['v' => '06', 'w' => '12'] as $visit => $hour) {
            $this->appointment("{$visit}1", "2026-08-10 {$hour}:00:00", "2026-08-10 {$hour}:30:00", ['visitId' => $visit]);
            $this->appointment("{$visit}2", "2026-08-10 {$hour}:30:00", "2026-08-10 {$hour}:45:00", ['visitId' => $visit]);
        }
        $this->appointment('w3', '2026-08-10 12:45:00', '2026-08-10 13:00:00', ['visitId' => 'w', 'status' => 'CANCELLED']);
        $this->signIn();
        $absent = fn (): array => array_column(\Arbeaute\Database\Sql::rows($this->pdo, "SELECT id FROM appointment WHERE status = 'NO_SHOW' ORDER BY id"), 'id');

        $this->call('POST', '/api/admin/appointments/v1/status', ['targetStatus' => 'NO_SHOW']);
        self::assertSame(['v1'], $absent());
        $this->call('POST', '/api/admin/appointments/w2/status', ['targetStatus' => 'NO_SHOW', 'scope' => 'visit']);
        self::assertSame(['v1', 'w1', 'w2'], $absent());
        self::assertSame(3, $this->rowCount('audit_event', "entityType = 'APPOINTMENT' AND action = 'UPDATED'"));

        // Rétablir reste soin par soin, quelle que soit la portée demandée.
        $this->call('POST', '/api/admin/appointments/w1/status', ['targetStatus' => 'CONFIRMED', 'scope' => 'visit']);
        self::assertSame(['v1', 'w2'], $absent());
    }

    public function testANoShowOnAPackageSessionAsksForADecision(): void
    {
        $customer = $this->customer();
        $this->insert('package', ['id' => 'pkg', 'slug' => 'pkg', 'name' => 'Cure', 'priceCents' => 30000, 'sessionCount' => 3, 'validityMonths' => 6]);
        $this->insert('package_service', ['packageId' => 'pkg', 'serviceId' => 'svc']);
        $this->insert('customer_package', ['id' => 'cp', 'packageId' => 'pkg', 'customerId' => $customer, 'packageNameSnapshot' => 'Cure', 'packagePriceCents' => 30000, 'sessionCountSnapshot' => 3, 'validityMonthsSnapshot' => 6, 'installmentCount' => 1]);
        $this->insert('customer_package_service', ['customerPackageId' => 'cp', 'serviceId' => 'svc']);
        $this->appointment('seance', '2026-08-10 06:00:00', '2026-08-10 06:30:00', ['customerId' => $customer]);
        $this->insert('package_session', ['id' => 'ps', 'customerPackageId' => 'cp', 'appointmentId' => 'seance']);
        $this->signIn();

        $detail = self::json($this->call('GET', '/api/admin/appointments/seance'));
        self::assertSame('Cure', self::at($detail, 'appointment.package.name'));
        self::assertSame(1, self::at($detail, 'appointment.package.usedSessions'));

        $this->call('POST', '/api/admin/appointments/seance/status', ['targetStatus' => 'NO_SHOW']);
        self::assertSame(1, $this->rowCount('package_session', "creditState = 'DECISION_REQUIRED'"));
        self::assertSame(1, self::at(self::json($this->call('GET', '/api/admin/session')), 'attention.packageCreditCount'));

        // Un bon Realdeals ne s'applique pas à une séance de forfait.
        $this->call('POST', '/api/admin/appointments/seance/realdeals', ['realdeals' => true]);
        self::assertSame(0, $this->rowCount('appointment', 'hasRealdeals = 1'));
    }

    public function testNotesAndRemovesARealdealsVoucher(): void
    {
        $this->appointment('rdv', '2026-08-10 06:00:00', '2026-08-10 06:30:00');
        $this->signIn();

        self::assertTrue(self::at(self::json($this->call('POST', '/api/admin/appointments/rdv/realdeals', ['realdeals' => true])), 'ok'));
        self::assertTrue(self::at(self::json($this->call('GET', '/api/admin/appointments/rdv')), 'appointment.hasRealdeals'));
        $this->call('POST', '/api/admin/appointments/rdv/realdeals', ['realdeals' => false]);
        self::assertSame(0, $this->rowCount('appointment', 'hasRealdeals = 1'));
        self::assertSame(404, $this->call('GET', '/api/admin/appointments/inconnu')->getStatusCode());
    }

    public function testShowsAVisitAndTheSendsAttachedToIt(): void
    {
        $lea = ['customerId' => $this->customer()];
        $this->appointment('a', '2026-08-10 06:00:00', '2026-08-10 06:30:00', $lea + ['visitId' => 'v', 'bookingId' => 'r']);
        $this->appointment('b', '2026-08-10 06:30:00', '2026-08-10 07:00:00', $lea + ['visitId' => 'v', 'bookingId' => 'r', 'serviceNameSnapshot' => 'Soin éclat']);
        $this->appointment('x', '2026-08-10 07:00:00', '2026-08-10 07:30:00', $lea + ['visitId' => 'v', 'bookingId' => 'r', 'status' => 'CANCELLED']);
        $this->appointment('plus-tard', '2026-08-17 06:00:00', '2026-08-17 06:30:00', $lea + ['bookingId' => 'r']);
        // Une date de la réservation passée à quelqu'un d'autre.
        $this->appointment('cedee', '2026-08-24 06:00:00', '2026-08-24 06:30:00', ['customerId' => $this->customer('zoe', 'zoe@example.ch'), 'bookingId' => 'r']);
        foreach (['BOOKING_CONFIRMATION' => 'a', 'BOOKING_RESCHEDULED' => 'b'] as $kind => $attachedTo) {
            \Arbeaute\Mail\Outbox::queue($this->pdo, $kind, 'lea@example.ch', ['subject' => 's', 'text' => 't', 'html' => 'h'], $attachedTo);
        }
        $this->signIn();
        $page = fn (string $id): array => self::json($this->call('GET', "/api/admin/appointments/{$id}"));
        $kinds = static function (array $body): array {
            $kinds = array_column(self::arrayAt($body, 'emailDeliveries'), 'kind');
            sort($kinds);

            return $kinds;
        };

        $second = $page('b');
        self::assertSame(['a', 'x'], array_column(self::arrayAt($second, 'visit'), 'id'));
        self::assertSame(['id' => 'x', 'serviceLabel' => 'Visage — Soin', 'startsAt' => '2026-08-10T07:00:00.000Z', 'status' => 'CANCELLED'], self::at($second, 'visit.1'));
        self::assertSame(['BOOKING_CONFIRMATION', 'BOOKING_RESCHEDULED'], $kinds($second));
        self::assertSame([], self::at($page('plus-tard'), 'visit'));
        self::assertSame(['BOOKING_CONFIRMATION'], $kinds($page('plus-tard')));
        self::assertSame([], $kinds($page('cedee')));

        $agenda = self::json($this->call('GET', '/api/admin/agenda?date=2026-08-17'));
        self::assertSame([null], array_column(self::arrayAt($agenda, 'appointments'), 'visitId'));
        self::assertSame(['v', 'v'], array_column(self::arrayAt(self::json($this->call('GET', '/api/admin/agenda?date=2026-08-10')), 'appointments'), 'visitId'));
    }

    /** La séance redonnée a déjà servi à un autre rendez-vous. */
    public function testSaysWhyASessionCannotComeBackIntoAFullPackage(): void
    {
        $this->customer();
        $this->insert('customer_package', ['id' => 'cp', 'customerId' => 'cus', 'packageNameSnapshot' => 'Cure', 'packagePriceCents' => 30000, 'sessionCountSnapshot' => 1, 'validityMonthsSnapshot' => 6, 'installmentCount' => 1]);
        $this->insert('customer_package_service', ['customerPackageId' => 'cp', 'serviceId' => 'svc']);
        $this->appointment('annulee', '2026-08-10 06:00:00', '2026-08-10 06:30:00', ['customerId' => 'cus', 'status' => 'CANCELLED']);
        $this->appointment('reprise', '2026-08-10 08:00:00', '2026-08-10 08:30:00', ['customerId' => 'cus']);
        $this->insert('package_session', ['id' => 'p1', 'customerPackageId' => 'cp', 'appointmentId' => 'annulee', 'creditState' => 'RETURNED']);
        $this->insert('package_session', ['id' => 'p2', 'customerPackageId' => 'cp', 'appointmentId' => 'reprise']);
        $this->signIn();

        $response = $this->call('POST', '/api/admin/appointments/annulee/status', ['targetStatus' => 'CONFIRMED']);

        self::assertSame(409, $response->getStatusCode(), (string) $response->getBody());
        self::assertStringContainsString('forfait', self::str(self::json($response), 'message'));
        self::assertSame(1, $this->rowCount('appointment', "id = 'annulee' AND status = 'CANCELLED'"));
    }

    /** @return array<string, mixed> les repères de chaque rendez-vous de la semaine, par identifiant */
    private function markers(string $date = '2026-08-10'): array
    {
        $markers = [];
        foreach (self::arrayAt(self::json($this->call('GET', "/api/admin/agenda?date={$date}")), 'appointments') as $appointment) {
            $markers[self::str($appointment, 'id')] = self::at($appointment, 'markers');
        }

        return $markers;
    }

    private const array NO_MARKER = ['allergies' => false, 'comment' => false, 'consentForm' => false, 'firstVisit' => false, 'absences' => 0, 'notes' => false];

    public function testFlagsWhatArzuShouldKnowBeforeAnAppointment(): void
    {
        $this->service('micro', ['categoryId' => 'cat', 'consentFormUrl' => '/media/uploads/consent/micro.pdf']);
        $this->customer();
        $this->customer('habituee', 'zoe@example.ch');
        $this->pdo->exec("UPDATE customer SET allergies = 'Latex', preferences = '' WHERE id = 'cus'");
        $this->pdo->exec("UPDATE customer SET internalNote = 'Préfère le matin' WHERE id = 'habituee'");
        $this->appointment('ancien', '2026-07-06 06:00:00', '2026-07-06 07:00:00', ['customerId' => 'habituee']);
        $this->appointment('absente', '2026-07-13 06:00:00', '2026-07-13 07:00:00', ['customerId' => 'habituee', 'status' => 'NO_SHOW']);
        $this->appointment('nouvelle', '2026-08-10 06:00:00', '2026-08-10 07:00:00', ['customerId' => 'cus', 'serviceId' => 'micro', 'comment' => 'Peau sensible']);
        $this->appointment('fidele', '2026-08-10 08:00:00', '2026-08-10 09:00:00', ['customerId' => 'habituee', 'comment' => '']);
        $this->appointment('sans-fiche', '2026-08-10 12:00:00', '2026-08-10 13:00:00');
        $this->signIn();

        self::assertSame([
            'nouvelle' => ['allergies' => true, 'comment' => true, 'consentForm' => true, 'firstVisit' => true] + self::NO_MARKER,
            'fidele' => ['allergies' => false, 'comment' => false, 'consentForm' => false, 'firstVisit' => false, 'absences' => 1, 'notes' => true],
            'sans-fiche' => self::NO_MARKER,
        ], $this->markers());
        $detail = self::json($this->call('GET', '/api/admin/appointments/nouvelle'));
        self::assertSame(['allergies' => 'Latex', 'preferences' => null, 'internalNote' => null], self::at($detail, 'appointment.customerNotes'));
        self::assertTrue(self::at($detail, 'appointment.markers.firstVisit'));
    }

    /** Une première visite de deux soins reste une première visite pour les deux. */
    public function testTheFirstVisitIsCountedByVisitAndNotByCancelledOrMissedOnes(): void
    {
        $this->customer();
        $this->appointment('annulee', '2026-07-06 06:00:00', '2026-07-06 07:00:00', ['customerId' => 'cus', 'status' => 'CANCELLED']);
        $this->appointment('un', '2026-08-10 06:00:00', '2026-08-10 07:00:00', ['customerId' => 'cus', 'visitId' => 'v']);
        $this->appointment('deux', '2026-08-10 07:00:00', '2026-08-10 08:00:00', ['customerId' => 'cus', 'visitId' => 'v']);
        $this->appointment('suite', '2026-08-11 07:00:00', '2026-08-11 08:00:00', ['customerId' => 'cus']);
        $this->signIn();

        $markers = $this->markers();
        self::assertSame([true, true, false], [self::at($markers, 'un.firstVisit'), self::at($markers, 'deux.firstVisit'), self::at($markers, 'suite.firstVisit')]);
    }
}
