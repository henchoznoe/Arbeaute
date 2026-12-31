<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Http;

use Arbeaute\Http\Messages;
use Arbeaute\Http\Session\Sessions;
use Arbeaute\Http\Session\SessionToken;
use Arbeaute\Reservation\LocalTime;
use DateTimeImmutable;

/** « Mes rendez-vous » : connexion par adresse ou par lien, déplacement, annulation, retrait. */
final class CustomerApiTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->bookableInstitute();
    }

    /** @return array<string, mixed> */
    private function bookThenForgetSession(string $startsAt = '2026-08-10T06:00:00.000Z'): array
    {
        $body = self::json($this->call('POST', '/api/bookings', ['startsAt' => $startsAt] + self::bookingBody()));
        $this->cookies = [];

        return $body;
    }

    public function testShowsTheUpcomingAppointments(): void
    {
        $this->bookThenForgetSession();
        self::assertSame(401, $this->call('GET', '/api/me')->getStatusCode());

        $dashboard = $this->dashboard();
        self::assertSame('Müller', self::at($dashboard, 'customer.lastName'));
        self::assertCount(1, (self::arrayAt($dashboard, 'upcoming')));
        self::assertSame('UPCOMING', self::at($dashboard, 'upcoming.0.state'));
        self::assertTrue(self::at($dashboard, 'upcoming.0.canChange'));
        self::assertSame('/reservation?service=svc', self::at($dashboard, 'upcoming.0.bookingPath'));

        self::assertSame(204, $this->call('DELETE', '/api/session')->getStatusCode());
        self::assertSame(401, $this->call('GET', '/api/me')->getStatusCode());
    }

    public function testASessionDiesWhenTheAddressOrPhoneChanges(): void
    {
        $this->call('POST', '/api/bookings', self::bookingBody());
        $this->dashboard();
        $this->pdo->exec("UPDATE customer SET phoneNormalized = '+41790000000'");

        self::assertSame(401, $this->call('GET', '/api/me')->getStatusCode());
    }

    public function testASessionLastsThirtyDays(): void
    {
        $this->call('POST', '/api/bookings', self::bookingBody());
        $this->dashboard();
        $this->clock->now = $this->clock->now->modify('+30 days -1 minute');
        self::assertSame(200, $this->call('GET', '/api/me')->getStatusCode());
        $this->clock->now = $this->clock->now->modify('+1 minute');

        self::assertSame(401, $this->call('GET', '/api/me')->getStatusCode());
    }

    public function testMovesAnAppointmentWithinTheBookableHours(): void
    {
        $this->call('POST', '/api/bookings', self::bookingBody());
        $id = self::str($this->dashboard(), 'upcoming.0.id');

        $days = self::arrayAt(self::json($this->call('GET', "/api/me/appointments/{$id}/availability?from=2026-08-10")), 'days');
        self::assertSame('08:00', self::at($days, '2026-08-10.slots.0.label'));

        $moved = self::json($this->call('POST', "/api/me/appointments/{$id}/move", ['startsAt' => '2026-08-10T12:00:00.000Z']));
        self::assertTrue(self::at($moved, 'ok'));
        self::assertSame('lea@example.ch', self::at($moved, 'notifiedEmail'));
        self::assertSame('2026-08-10T12:00:00.000Z', self::at($this->dashboard(), 'upcoming.0.startsAt'));
        self::assertSame(['confirmed:simple', 'rescheduled'], $this->notifier->sent);

        $invalid = $this->call('POST', "/api/me/appointments/{$id}/move", ['startsAt' => 'demain']);
        self::assertSame(422, $invalid->getStatusCode());
    }

    public function testCancelsUntilTheDeadlineThenRefuses(): void
    {
        // Lundi à 8 h, réservé le mercredi : la limite est vendredi à 8 h.
        $this->clock->now = new DateTimeImmutable('2026-08-05T10:00:00.000Z');
        $this->call('POST', '/api/bookings', self::bookingBody());
        $id = self::str($this->dashboard(), 'upcoming.0.id');

        $this->clock->now = new DateTimeImmutable('2026-08-07T06:00:00.000Z');
        self::assertSame('vendredi 7 août 2026 à 08:00', self::at($this->dashboard(), 'upcoming.0.changeDeadlineLabel'));
        $late = $this->call('POST', "/api/me/appointments/{$id}/cancel");
        self::assertSame(409, $late->getStatusCode());

        $this->clock->now = new DateTimeImmutable('2026-08-07T05:00:00.000Z');
        self::assertTrue(self::at(self::json($this->call('POST', "/api/me/appointments/{$id}/cancel")), 'ok'));
        self::assertSame('CANCELLED', self::at($this->dashboard(), 'history.0.state'));
        self::assertSame(['confirmed:simple', 'cancelled'], $this->notifier->sent);
    }

    public function testCannotTouchSomeoneElsesAppointment(): void
    {
        $this->call('POST', '/api/bookings', self::bookingBody());
        $id = self::str($this->dashboard(), 'upcoming.0.id');
        $this->call('POST', '/api/bookings', ['email' => 'autre@example.ch', 'startsAt' => '2026-08-10T12:00:00.000Z'] + self::bookingBody());
        $this->signInCustomer('autre@example.ch');

        self::assertSame(409, $this->call('POST', "/api/me/appointments/{$id}/cancel")->getStatusCode());
        foreach (['availability', 'next'] as $read) {
            $refused = $this->call('GET', "/api/me/appointments/{$id}/{$read}?from=2026-08-10");
            self::assertSame(409, $refused->getStatusCode());
            self::assertSame(Messages::MOVE_UNAVAILABLE, self::at(self::json($refused), 'message'));
        }
    }

    /** Un calendrier vide ferait croire que rien n'est libre. */
    public function testTheMoveCalendarSaysWhenTheSessionIsOver(): void
    {
        $this->call('POST', '/api/bookings', self::bookingBody());
        $id = self::str($this->dashboard(), 'upcoming.0.id');
        $this->cookies = [];

        foreach (['availability', 'next'] as $read) {
            $refused = $this->call('GET', "/api/me/appointments/{$id}/{$read}?from=2026-08-10");
            self::assertSame(401, $refused->getStatusCode());
            self::assertSame(Messages::CUSTOMER_SESSION_EXPIRED, self::at(self::json($refused), 'message'));
        }
    }

    /** De quoi proposer « Réserver pour Léa ? », à elle seule. */
    public function testTellsTheBookingPageWhoIsSignedIn(): void
    {
        $this->call('POST', '/api/bookings', self::bookingBody());
        self::assertNull(self::at(self::json($this->call('GET', '/api/me/packages')), 'customer'));
        $this->signInCustomer();

        self::assertSame(['name' => 'Léa', 'email' => 'lea@example.ch'], self::at(self::json($this->call('GET', '/api/me/packages')), 'customer'));
    }

    public function testWithdrawsAPendingRequest(): void
    {
        $this->settings(['lateRequestsEnabled' => 1]);
        $this->clock->now = new DateTimeImmutable('2026-08-10T06:00:00.000Z');
        $this->call('POST', '/api/late-requests', ['startsAt' => '2026-08-10T08:00:00.000Z'] + self::bookingBody());
        $requestId = self::str($this->dashboard(), 'pendingRequests.0.id');

        self::assertTrue(self::at(self::json($this->call('POST', "/api/me/late-requests/{$requestId}/withdraw")), 'ok'));
        self::assertSame(409, $this->call('POST', "/api/me/late-requests/{$requestId}/withdraw")->getStatusCode());
        self::assertSame([], self::at($this->dashboard(), 'pendingRequests'));
    }

    public function testBooksANewSessionOfAnOpenPackage(): void
    {
        $this->insert('package', ['id' => 'pkg', 'slug' => 'cure', 'name' => 'Cure éclat', 'priceCents' => 30000, 'sessionCount' => 3]);
        $this->insert('package_service', ['packageId' => 'pkg', 'serviceId' => 'svc']);
        $this->call('POST', '/api/package-purchases', ['packageId' => 'pkg', 'installmentCount' => 1] + self::bookingBody());
        $packageId = self::str($this->dashboard(), 'packages.0.id');

        $body = self::json($this->call('POST', '/api/me/package-sessions', [
            'customerPackageId' => $packageId, 'serviceId' => 'svc', 'startsAt' => '2026-08-10T07:00:00.000Z', 'consent' => true,
        ]));

        self::assertTrue(self::at($body, 'ok'));
        self::assertSame('Inclus dans le forfait', self::at($body, 'appointment.priceLabel'));
        self::assertSame(1, self::at($body, 'appointment.remainingCredits'));
        $dashboard = $this->dashboard();
        self::assertSame("Prix total du forfait : 300\u{00A0}CHF · paiement en une fois sur place", self::at($dashboard, 'upcoming.0.priceLabel'));
        self::assertSame('Séance incluse dans Cure éclat', self::at($dashboard, 'upcoming.1.priceLabel'));
        self::assertSame('Valable jusqu’au mardi 10 août 2027', self::at($dashboard, 'packages.0.validityLabel'));
    }

    public function testAcceptsTheCookieOfASessionOpenedByTheNextJsVersion(): void
    {
        $this->customer('cus', 'lea@example.ch');
        $this->cookies[Sessions::CUSTOMER_COOKIE] = SessionToken::create('customer', 'cus', 1, 900, self::SECRET, LocalTime::toMilliseconds($this->clock->now()));

        self::assertSame(200, $this->call('GET', '/api/me')->getStatusCode());
    }

    /** @return list<string> les soins de 08:00 et 08:30, réservés en une visite */
    private function bookVisit(): array
    {
        $this->service('svc2', ['categoryId' => 'cat', 'durationMinutes' => 30, 'name' => 'Épilation']);
        $body = self::bookingBody(['visits' => [['startsAt' => '2026-08-10T06:00:00.000Z', 'services' => [['serviceId' => 'svc'], ['serviceId' => 'svc2']]]]]);
        unset($body['serviceId'], $body['startsAt']);
        self::assertSame(201, $this->call('POST', '/api/bookings', $body)->getStatusCode());
        $this->notifier->sent = [];
        $dashboard = $this->dashboard();

        return [self::str($dashboard, 'upcoming.0.id'), self::str($dashboard, 'upcoming.1.id')];
    }

    public function testDescribesTheWholeVisitOnEachOfItsServices(): void
    {
        $this->bookVisit();

        $dashboard = $this->dashboard();
        self::assertNotNull(self::at($dashboard, 'upcoming.0.visitId'));
        foreach (['visitId', 'changeDeadlineLabel', 'calendar'] as $field) {
            self::assertSame(self::at($dashboard, "upcoming.0.{$field}"), self::at($dashboard, "upcoming.1.{$field}"), $field);
        }
        self::assertStringContainsString("DTSTART:20260810T060000Z\r\nDTEND:20260810T070000Z", self::str($dashboard, 'upcoming.1.calendar'));

        // Limite passée pour le premier soin, pas pour le second.
        $this->pdo->exec("UPDATE appointment SET createdAt = '2026-08-01 08:00:00'");
        $this->clock->now = new DateTimeImmutable('2026-08-07T06:15:00.000Z');
        $this->cookies = [];
        $late = $this->dashboard();
        self::assertSame([false, false], [self::at($late, 'upcoming.0.canChange'), self::at($late, 'upcoming.1.canChange')]);
    }

    public function testSaysTheVisitCanBeTightenedOnlyWhenAServiceLeftAHole(): void
    {
        $this->service('svc2', ['categoryId' => 'cat', 'durationMinutes' => 30, 'name' => 'Épilation']);
        $this->service('svc3', ['categoryId' => 'cat', 'durationMinutes' => 30, 'name' => 'Sourcils']);
        $services = [['serviceId' => 'svc'], ['serviceId' => 'svc2'], ['serviceId' => 'svc3']];
        $body = self::bookingBody(['visits' => [['startsAt' => '2026-08-10T06:00:00.000Z', 'services' => $services]]]);
        unset($body['serviceId'], $body['startsAt']);
        self::assertSame(201, $this->call('POST', '/api/bookings', $body)->getStatusCode());

        $booked = $this->dashboard();
        self::assertFalse(self::at($booked, 'upcoming.0.canTighten'));

        $middle = self::str($booked, 'upcoming.1.id');
        self::assertSame(200, $this->call('POST', "/api/me/appointments/{$middle}/cancel")->getStatusCode());
        $holed = $this->dashboard();
        self::assertSame([true, true], [self::at($holed, 'upcoming.0.canTighten'), self::at($holed, 'upcoming.1.canTighten')]);
    }

    public function testMovesAWholeVisitFromAnyOfItsServices(): void
    {
        [, $second] = $this->bookVisit();

        $slots = self::arrayAt(self::json($this->call('GET', "/api/me/appointments/{$second}/availability?from=2026-08-10")), 'days.2026-08-10.slots');
        // La visite dure une heure et la matinée finit à 11:30.
        self::assertContains('10:30', array_column($slots, 'label'));
        self::assertNotContains('10:45', array_column($slots, 'label'));

        $moved = self::json($this->call('POST', "/api/me/appointments/{$second}/move", ['startsAt' => '2026-08-10T06:15:00.000Z']));
        self::assertTrue(self::at($moved, 'ok'));
        self::assertStringContainsString("DTSTART:20260810T061500Z\r\nDTEND:20260810T071500Z", self::str($moved, 'calendar'));
        self::assertSame(['visit-rescheduled:2'], $this->notifier->sent);

        $this->call('POST', '/api/me/appointments/' . $second . '/cancel', ['scope' => 'visit']);
        $this->call('POST', '/api/admin/session', self::credentials());
        $history = self::arrayAt(self::json($this->call('GET', '/api/admin/activity?topic=appointments&actor=site')), 'rows');
        $lines = array_map(static fn (mixed $row): string => self::str($row, 'event.action') . ' ' . count(self::arrayAt($row, 'group')), $history);
        sort($lines);
        // Réservés un par un dans le journal, puis déplacés et annulés ensemble.
        self::assertSame(['CANCELLED 2', 'CREATED 0', 'CREATED 0', 'RESCHEDULED 2'], $lines);
    }

    public function testCancelsOneServiceThenTheRest(): void
    {
        [$first, $second] = $this->bookVisit();

        $one = self::json($this->call('POST', "/api/me/appointments/{$first}/cancel"));
        self::assertSame('Votre soin a bien été annulé. Le reste de votre rendez-vous est maintenu.', self::at($one, 'message'));
        self::assertSame(['visit-cancelled:1/1'], $this->notifier->sent);

        $rest = self::json($this->call('POST', "/api/me/appointments/{$second}/cancel"));
        self::assertSame('Votre rendez-vous a bien été annulé.', self::at($rest, 'message'));
        self::assertSame(['visit-cancelled:1/1', 'cancelled'], $this->notifier->sent);
    }

    public function testCancelsAWholeVisit(): void
    {
        [, $second] = $this->bookVisit();

        self::assertTrue(self::at(self::json($this->call('POST', "/api/me/appointments/{$second}/cancel", ['scope' => 'visit'])), 'ok'));
        self::assertSame(['visit-cancelled:2/0'], $this->notifier->sent);
        self::assertSame([], self::at($this->dashboard(), 'upcoming'));
    }

    public function testCannotTouchSomeoneElsesVisit(): void
    {
        [$first] = $this->bookVisit();
        $this->call('POST', '/api/bookings', ['email' => 'autre@example.ch', 'startsAt' => '2026-08-10T12:00:00.000Z'] + self::bookingBody());
        $this->signInCustomer('autre@example.ch');
        $this->notifier->sent = [];

        self::assertSame(409, $this->call('POST', "/api/me/appointments/{$first}/cancel", ['scope' => 'visit'])->getStatusCode());
        self::assertSame(409, $this->call('POST', "/api/me/appointments/{$first}/move", ['startsAt' => '2026-08-10T08:00:00.000Z'])->getStatusCode());
        self::assertSame([], $this->notifier->sent);
    }

    /** @return array<string, mixed> */
    private function dashboard(): array
    {
        if (!isset($this->cookies[Sessions::CUSTOMER_COOKIE])) {
            $this->signInCustomer();
        }

        return self::json($this->call('GET', '/api/me'));
    }

    public function testOffersNoHourPastTheEndOfThePackage(): void
    {
        $this->insert('package', ['id' => 'pkg', 'slug' => 'cure', 'name' => 'Cure éclat', 'priceCents' => 30000, 'sessionCount' => 2, 'validityMonths' => 1]);
        $this->insert('package_service', ['packageId' => 'pkg', 'serviceId' => 'svc']);
        $this->call('POST', '/api/package-purchases', ['packageId' => 'pkg', 'installmentCount' => 1] + self::bookingBody());
        // Seule séance du forfait, elle en fixe le début : rien ne la borne.
        $first = self::str($this->dashboard(), 'upcoming.0.id');
        $slots = fn (string $id, string $day): array => self::arrayAt(self::json($this->call('GET', "/api/me/appointments/{$id}/availability?from={$day}")), "days.{$day}.slots");
        self::assertNotSame([], $slots($first, '2026-09-21'));

        $this->call('POST', '/api/me/package-sessions', ['customerPackageId' => self::str($this->dashboard(), 'packages.0.id'), 'serviceId' => 'svc', 'startsAt' => '2026-08-17T07:00:00.000Z', 'consent' => true]);
        $second = self::str($this->dashboard(), 'upcoming.1.id');

        // Première séance le 10 août, un mois de validité.
        self::assertNotSame([], $slots($second, '2026-09-07'));
        self::assertSame([], $slots($second, '2026-09-14'));
        // Le dernier jour, une heure proposée peut encore tomber après la fin.
        $this->pdo->exec("UPDATE customer_package SET expiresAtOverride = '2026-08-17 07:15:00'");
        $refused = $this->call('POST', "/api/me/appointments/{$second}/move", ['startsAt' => '2026-08-17T08:00:00.000Z']);
        self::assertSame(409, $refused->getStatusCode(), (string) $refused->getBody());
        self::assertStringContainsString('fin de votre forfait', self::str(self::json($refused), 'message'));
    }

    public function testForgetsARequestOnceItsHourHasPassed(): void
    {
        $this->settings(['lateRequestsEnabled' => 1]);
        $this->clock->now = new DateTimeImmutable('2026-08-10T06:00:00.000Z');
        $this->call('POST', '/api/late-requests', ['startsAt' => '2026-08-10T08:00:00.000Z'] + self::bookingBody());
        self::assertCount(1, self::arrayAt($this->dashboard(), 'pendingRequests'));

        $this->clock->now = new DateTimeImmutable('2026-08-10T08:00:00.000Z');
        self::assertSame([], self::at($this->dashboard(), 'pendingRequests'));
    }
}
