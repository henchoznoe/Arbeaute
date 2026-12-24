<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Http;

use DateTimeImmutable;

/** Le bilan et les prix convenus. Mercredi 16 septembre 2026, midi. */
final class AdminReportApiTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->clock->now = new DateTimeImmutable('2026-09-16T10:00:00Z');
        $this->bookableInstitute();
        $this->customer('lea', 'lea@example.ch');
        $this->customer('zoe', 'zoe@example.ch');
        self::assertSame(204, $this->call('POST', '/api/admin/session', ['password' => 'mot-de-passe-de-test'])->getStatusCode());
        $this->appointment('aout', '2026-08-31 07:00:00', '2026-08-31 08:00:00', ['customerId' => 'lea']);
        $this->appointment('lea', '2026-09-07 07:00:00', '2026-09-07 08:00:00', ['customerId' => 'lea', 'visitId' => 'v']);
        $this->appointment('lea-suite', '2026-09-07 08:00:00', '2026-09-07 09:00:00', ['customerId' => 'lea', 'visitId' => 'v', 'servicePriceCents' => 5000, 'serviceNameSnapshot' => 'Masque']);
        $this->appointment('zoe', '2026-09-14 07:00:00', '2026-09-14 08:00:00', ['customerId' => 'zoe', 'hasRealdeals' => 1]);
        $this->appointment('absent', '2026-09-14 12:00:00', '2026-09-14 13:00:00', ['status' => 'NO_SHOW']);
        $this->appointment('annule', '2026-09-14 13:00:00', '2026-09-14 14:00:00', ['status' => 'CANCELLED']);
        $this->appointment('prevu', '2026-09-21 07:00:00', '2026-09-21 08:00:00', ['customerId' => 'zoe']);
    }

    public function testReportsTheMonthInProgress(): void
    {
        $report = self::json($this->call('GET', '/api/admin/report'));

        self::assertSame('2026-09', self::at($report, 'period'));
        self::assertSame(
            ['visits' => 2, 'revenueCents' => 14000, 'workedMinutes' => 180, 'absences' => 1, 'people' => 2, 'newPeople' => 1, 'plannedVisits' => 1, 'plannedCents' => 9000],
            self::at($report, 'totals'),
        );
        // Un mois entamé ne se compare pas à un mois entier.
        self::assertNull(self::at($report, 'previous'));
        self::assertCount(12, self::arrayAt($report, 'months'));
        self::assertSame(['month' => '2026-08', 'revenueCents' => 9000, 'plannedCents' => 0], self::at($report, 'months.10'));
        self::assertSame(['month' => '2026-09', 'revenueCents' => 14000, 'plannedCents' => 9000], self::at($report, 'months.11'));
        self::assertSame(
            [['label' => 'Visage — Soin', 'count' => 2, 'revenueCents' => 9000], ['label' => 'Visage — Masque', 'count' => 1, 'revenueCents' => 5000]],
            self::at($report, 'services'),
        );
    }

    public function testMeasuresQuietHoursOnTheOpeningTime(): void
    {
        $hours = [];
        foreach (self::arrayAt(self::json($this->call('GET', '/api/admin/report?period=2026-09')), 'hours') as $cell) {
            $hours[self::str($cell, 'dayOfWeek') . '-' . self::str($cell, 'hour')] = [self::at($cell, 'openMinutes'), self::at($cell, 'bookedMinutes')];
        }

        // Deux lundis écoulés ; à 9 h, Léa puis Zoé ; une absence laisse l'heure vide.
        self::assertSame([120, 120], $hours['1-9']);
        self::assertSame([120, 60], $hours['1-10']);
        self::assertSame([60, 0], $hours['1-11']);
        self::assertSame([120, 0], $hours['1-14']);
        self::assertArrayNotHasKey('1-12', $hours);
    }

    public function testComparesAFinishedPeriodAndReadsAYear(): void
    {
        $this->clock->now = new DateTimeImmutable('2026-10-02T10:00:00Z');
        self::assertSame(9000, self::at(self::json($this->call('GET', '/api/admin/report?period=2026-09')), 'previous.revenueCents'));

        $year = self::json($this->call('GET', '/api/admin/report?period=2026'));
        self::assertSame('2026-01', self::at($year, 'months.0.month'));
        self::assertSame(32000, self::at($year, 'totals.revenueCents'));
        self::assertSame(2, self::at($year, 'totals.newPeople'));
        self::assertSame('2026-10', self::at(self::json($this->call('GET', '/api/admin/report?period=2026-13')), 'period'));
    }

    public function testAnAgreedPriceReplacesTheCatalogueOne(): void
    {
        self::assertSame(200, $this->call('POST', '/api/admin/appointments/lea/price', ['priceCents' => 7050])->getStatusCode());
        self::assertSame(12050, self::at(self::json($this->call('GET', '/api/admin/report')), 'totals.revenueCents'));
        self::assertSame(1, $this->rowCount('audit_event', "changes LIKE '%\"priceCents\":7050%'"));
        self::assertSame(400, $this->call('POST', '/api/admin/appointments/lea/price', ['priceCents' => -100])->getStatusCode());
        self::assertSame(404, $this->call('POST', '/api/admin/appointments/inconnu/price', ['priceCents' => 100])->getStatusCode());

        $this->insert('customer_package', ['id' => 'cp', 'customerId' => 'lea', 'packageNameSnapshot' => 'Cure', 'packagePriceCents' => 30000, 'sessionCountSnapshot' => 2, 'validityMonthsSnapshot' => 6, 'installmentCount' => 1]);
        $this->insert('customer_package_service', ['customerPackageId' => 'cp', 'serviceId' => 'svc']);
        $this->insert('package_session', ['id' => 'ps', 'customerPackageId' => 'cp', 'appointmentId' => 'lea']);
        self::assertSame(409, $this->call('POST', '/api/admin/appointments/lea/price', ['priceCents' => 100])->getStatusCode());
    }

    public function testANewAppointmentCanCarryItsOwnPrice(): void
    {
        $form = ['serviceId' => 'svc', 'date' => '2026-09-28', 'time' => '09:00', 'firstName' => 'Léa', 'lastName' => 'Müller', 'email' => 'lea@example.ch', 'phone' => '079 123 45 67', 'priceCents' => 0];
        $id = self::str(self::json($this->call('POST', '/api/admin/appointments', $form)), 'appointmentId');
        self::assertSame(1, $this->rowCount('appointment', "id = '{$id}' AND servicePriceCents = 0"));
        self::assertSame(400, $this->call('POST', '/api/admin/appointments', [...$form, 'time' => '10:00', 'priceCents' => -1])->getStatusCode());

        // Corriger le nom ne ramène pas le prix du catalogue.
        unset($form['priceCents']);
        $this->call('POST', "/api/admin/appointments/{$id}", [...$form, 'firstName' => 'Léane']);
        self::assertSame(1, $this->rowCount('appointment', "id = '{$id}' AND servicePriceCents = 0 AND customerFirstName = 'Léane'"));

        $series = [...$form, 'date' => '2026-10-05', 'occurrenceCount' => 2, 'intervalWeeks' => 1, 'priceCents' => 4000];
        self::assertSame(200, $this->call('POST', '/api/admin/appointment-series', $series)->getStatusCode());
        self::assertSame(2, $this->rowCount('appointment', 'servicePriceCents = 4000'));
    }
}
