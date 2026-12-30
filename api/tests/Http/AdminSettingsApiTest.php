<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Http;

use Arbeaute\Database\Sql;

/** Semaine habituelle, jours particuliers, jours affichés et règles de réservation. */
final class AdminSettingsApiTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->bookableInstitute();
        self::assertSame(204, $this->call('POST', '/api/admin/session', self::credentials())->getStatusCode());
    }

    public function testAddsAndRemovesWeeklyHoursWithoutOverlap(): void
    {
        self::assertTrue(self::at(self::json($this->call('POST', '/api/admin/weekly-availability', ['dayOfWeek' => 2, 'startTime' => '09:00', 'endTime' => '12:00'])), 'ok'));
        self::assertSame('overlap-range', self::at(self::json($this->call('POST', '/api/admin/weekly-availability', ['dayOfWeek' => 2, 'startTime' => '11:00', 'endTime' => '13:00'])), 'error'));
        self::assertSame('invalid-range', self::at(self::json($this->call('POST', '/api/admin/weekly-availability', ['dayOfWeek' => 2, 'startTime' => '14:00', 'endTime' => '13:00'])), 'error'));

        $id = self::str(Sql::rows($this->pdo, 'SELECT id FROM weekly_availability WHERE dayOfWeek = 2')[0] ?? [], 'id');
        self::assertSame(200, $this->call('DELETE', "/api/admin/weekly-availability/{$id}")->getStatusCode());
        self::assertSame(0, $this->rowCount('weekly_availability', 'dayOfWeek = 2'));
        self::assertSame(2, $this->rowCount('audit_event', "entityType = 'WEEKLY_AVAILABILITY'"));
    }

    public function testCreatesVacationsAsOneGroupThenRemovesThem(): void
    {
        $created = self::json($this->call('POST', '/api/admin/availability-exceptions', ['type' => 'AVAILABLE', 'date' => '2026-08-10', 'endDate' => '2026-08-14', 'shortcut' => 'VACATION']));
        self::assertSame(5, self::at($created, 'count'));
        self::assertSame(5, $this->rowCount('availability_exception', "type = 'UNAVAILABLE' AND label = 'Vacances'"));
        // Minuit heure suisse, jusqu'au lendemain minuit.
        self::assertSame(['2026-08-09 22:00:00.000', '2026-08-10 22:00:00.000'], array_values(Sql::rows($this->pdo, 'SELECT startsAt, endsAt FROM availability_exception ORDER BY startsAt LIMIT 1')[0] ?? []));

        self::assertSame('overlap-exception', self::at(self::json($this->call('POST', '/api/admin/availability-exceptions', ['type' => 'AVAILABLE', 'date' => '2026-08-12', 'startTime' => '09:00', 'endTime' => '10:00'])), 'error'));
        self::assertSame('range-too-long', self::at(self::json($this->call('POST', '/api/admin/availability-exceptions', ['type' => 'UNAVAILABLE', 'date' => '2026-09-01', 'endDate' => '2036-09-01', 'shortcut' => 'ALL_DAY'])), 'error'));

        // L'agenda public ne propose plus rien ces jours-là.
        self::assertSame('CLOSED', self::at(self::json($this->call('GET', '/api/availability?serviceId=svc&from=2026-08-10&to=2026-08-10')), 'days.2026-08-10.state'));

        $listed = self::json($this->call('GET', '/api/admin/availability?month=2026-08'));
        self::assertSame('2026-08', self::at($listed, 'monthKey'));
        self::assertCount(5, self::arrayAt($listed, 'exceptions'));
        $groupId = self::str($listed, 'exceptions.0.groupId');

        self::assertSame('C’est supprimé.', self::at(self::json($this->call('DELETE', "/api/admin/availability-exception-groups/{$groupId}")), 'message'));
        self::assertSame(409, $this->call('DELETE', "/api/admin/availability-exception-groups/{$groupId}")->getStatusCode());
    }

    public function testVacationsCoverAPauseAndOutliveIt(): void
    {
        $url = '/api/admin/availability-exceptions';
        $pause = ['type' => 'UNAVAILABLE', 'date' => '2026-08-10', 'startTime' => '10:00', 'endTime' => '10:30', 'label' => 'Pause'];
        $vacation = ['type' => 'UNAVAILABLE', 'date' => '2026-08-10', 'endDate' => '2026-08-14', 'shortcut' => 'VACATION'];
        self::assertSame(200, $this->call('POST', $url, $pause)->getStatusCode());
        $pauseGroup = self::str(Sql::rows($this->pdo, "SELECT groupId FROM availability_exception WHERE label = 'Pause'")[0] ?? [], 'groupId');

        self::assertSame(5, self::at(self::json($this->call('POST', $url, $vacation)), 'count'));
        // Retirer la pause ne rouvre pas son heure en pleines vacances.
        self::assertSame(200, $this->call('DELETE', "/api/admin/availability-exception-groups/{$pauseGroup}")->getStatusCode());
        self::assertSame('CLOSED', self::at(self::json($this->call('GET', '/api/availability?serviceId=svc&from=2026-08-10')), 'days.2026-08-10.state'));

        // Tout est déjà fermé : rien à ajouter.
        self::assertSame('already-closed', self::at(self::json($this->call('POST', $url, $vacation)), 'error'));
        self::assertSame('already-closed', self::at(self::json($this->call('POST', $url, $pause)), 'error'));
        // Un jour de plus suffit.
        self::assertSame(6, self::at(self::json($this->call('POST', $url, ['endDate' => '2026-08-15'] + $vacation)), 'count'));
        // Une ouverture, elle, ne passe toujours pas sur une fermeture.
        self::assertSame('overlap-exception', self::at(self::json($this->call('POST', $url, ['type' => 'AVAILABLE'] + $pause)), 'error'));
    }

    public function testTwoPausesSideBySideAlreadyCloseTheHour(): void
    {
        $url = '/api/admin/availability-exceptions';
        foreach ([['10:00', '10:30'], ['10:30', '11:00']] as [$start, $end]) {
            self::assertSame(200, $this->call('POST', $url, ['type' => 'UNAVAILABLE', 'date' => '2026-08-10', 'startTime' => $start, 'endTime' => $end])->getStatusCode());
        }

        self::assertSame('already-closed', self::at(self::json($this->call('POST', $url, ['type' => 'UNAVAILABLE', 'date' => '2026-08-10', 'startTime' => '10:00', 'endTime' => '11:00'])), 'error'));
        self::assertSame(200, $this->call('POST', $url, ['type' => 'UNAVAILABLE', 'date' => '2026-08-10', 'startTime' => '10:00', 'endTime' => '11:15'])->getStatusCode());
    }

    public function testListsTheVisitsStillToComeWithoutNamingAnyone(): void
    {
        $this->customer('lea', 'lea@example.ch');
        $this->appointment('passe', '2026-08-08 06:00:00', '2026-08-08 07:00:00');
        $this->appointment('soin1', '2026-08-10 06:00:00', '2026-08-10 07:00:00', ['visitId' => 'visite', 'customerId' => 'lea']);
        $this->appointment('soin2', '2026-08-10 07:00:00', '2026-08-10 08:00:00', ['visitId' => 'visite', 'customerId' => 'lea']);
        // Déjà commencée : « Prévenir une journée » ne la montre plus.
        $this->appointment('encours', '2026-08-08 23:30:00', '2026-08-09 00:30:00', ['visitId' => 'commencee', 'customerId' => 'lea']);
        $this->appointment('ensuite', '2026-08-09 00:30:00', '2026-08-09 01:00:00', ['visitId' => 'commencee', 'customerId' => 'lea']);
        $this->appointment('annule', '2026-08-11 06:00:00', '2026-08-11 07:00:00', ['status' => 'CANCELLED']);

        self::assertSame([
            ['visit' => 'visite/lea', 'startsAt' => '2026-08-10T06:00:00.000Z', 'endsAt' => '2026-08-10T07:00:00.000Z'],
            ['visit' => 'visite/lea', 'startsAt' => '2026-08-10T07:00:00.000Z', 'endsAt' => '2026-08-10T08:00:00.000Z'],
        ], self::at(self::json($this->call('GET', '/api/admin/availability?month=2026-08')), 'upcoming'));
    }

    public function testCopiesTheUsualHoursOfADayOntoADate(): void
    {
        self::assertSame(2, self::at(self::json($this->call('POST', '/api/admin/availability-exceptions', ['type' => 'AVAILABLE', 'date' => '2026-08-15', 'shortcut' => 'COPY_WEEKLY', 'copyDayOfWeek' => '1'])), 'count'));
        self::assertSame(2, $this->rowCount('availability_exception', "type = 'AVAILABLE' AND label = 'Horaires copiés'"));
        self::assertSame('invalid-exception', self::at(self::json($this->call('POST', '/api/admin/availability-exceptions', ['type' => 'AVAILABLE', 'date' => '2026-08-16', 'shortcut' => 'COPY_WEEKLY', 'copyDayOfWeek' => '3'])), 'error'));
    }

    public function testSavesTheVisibleDaysInAgendaOrder(): void
    {
        self::assertTrue(self::at(self::json($this->call('POST', '/api/admin/settings/agenda', ['visibleDays' => ['0', '2', '1']])), 'ok'));
        self::assertSame([1, 2, 0], self::at(self::json($this->call('GET', '/api/admin/settings/agenda')), 'visibleDays'));
        self::assertSame(400, $this->call('POST', '/api/admin/settings/agenda', ['visibleDays' => []])->getStatusCode());
        self::assertSame(400, $this->call('POST', '/api/admin/settings/agenda', ['visibleDays' => ['9']])->getStatusCode());
        self::assertSame(1, $this->rowCount('audit_event', "entityType = 'AGENDA_SETTINGS'"));
    }

    public function testSavesBookingRulesWithinTheirBounds(): void
    {
        $rules = ['minBookingNoticeHours' => 24, 'bookingHorizonMonths' => 2, 'slotIntervalMinutes' => 30, 'lateRequestsEnabled' => true, 'lateRequestFloorHours' => 3];
        self::assertTrue(self::at(self::json($this->call('POST', '/api/admin/settings/booking', $rules)), 'ok'));
        self::assertSame($rules, self::at(self::json($this->call('GET', '/api/admin/settings/booking')), 'settings'));

        self::assertSame(400, $this->call('POST', '/api/admin/settings/booking', ['slotIntervalMinutes' => 7] + $rules)->getStatusCode());
        // Le délai doit rester plus court que la période réservable (un mois de 28 jours).
        self::assertSame(400, $this->call('POST', '/api/admin/settings/booking', ['minBookingNoticeHours' => 672, 'bookingHorizonMonths' => 1] + $rules)->getStatusCode());
        self::assertSame(1, $this->rowCount('audit_event', "entityType = 'BOOKING_SETTINGS'"));
    }
}
