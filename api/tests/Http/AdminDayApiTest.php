<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Http;

use Arbeaute\Database\Sql;

/** Prévenir ou annuler une journée, et poser une pause. Dimanche 9 août 2026. */
final class AdminDayApiTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->bookableInstitute();
        $this->customer('lea', 'lea@example.ch');
        $this->customer('zoe', 'zoe@example.ch');
        self::assertSame(204, $this->call('POST', '/api/admin/session', self::credentials())->getStatusCode());
        // Léa vient pour deux soins, Zoé n'a pas d'adresse, le troisième est la veille.
        $lea = ['customerId' => 'lea', 'customerEmail' => 'lea@example.ch', 'visitId' => 'visite'];
        $this->appointment('lea1', '2026-08-10 07:00:00', '2026-08-10 07:30:00', $lea);
        $this->appointment('lea2', '2026-08-10 07:30:00', '2026-08-10 08:00:00', $lea);
        $this->appointment('zoe1', '2026-08-10 12:00:00', '2026-08-10 12:30:00', ['customerId' => 'zoe', 'customerPhone' => '+41790000000']);
        $this->appointment('autre', '2026-08-11 07:00:00', '2026-08-11 07:30:00', ['customerId' => 'lea', 'customerEmail' => 'lea@example.ch']);
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private static function form(array $overrides = []): array
    {
        return [...['date' => '2026-08-10', 'action' => 'cancel', 'appointmentIds' => ['lea1', 'zoe1'], 'message' => 'Je suis malade.', 'closeDay' => true], ...$overrides];
    }

    public function testListsTheVisitsOfTheDayOnce(): void
    {
        $day = self::json($this->call('GET', '/api/admin/day?date=2026-08-10'));
        self::assertSame(['lea1', 'zoe1'], array_column(self::arrayAt($day, 'visits'), 'id'));
        self::assertCount(2, self::arrayAt($day, 'visits.0.serviceLabels'));
        self::assertSame([true, false], array_column(self::arrayAt($day, 'visits'), 'hasEmail'));
    }

    public function testCancelsTheDayWarnsEveryoneAndClosesIt(): void
    {
        $response = $this->call('POST', '/api/admin/day', self::form());
        $body = self::json($response);

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame('2 rendez-vous sont annulés. Un e-mail part. La journée est fermée : personne ne peut plus réserver ce jour-là.', self::at($body, 'message'));
        self::assertSame([['name' => 'Dupont', 'phone' => '+41790000000']], self::at($body, 'toCall'));
        self::assertSame(['visit-cancelled:2/0:Je suis malade.', 'visit-cancelled:1/0:Je suis malade.'], $this->notifier->sent);
        self::assertSame(3, $this->rowCount('appointment', "status = 'CANCELLED'"));
        self::assertSame(1, $this->rowCount('appointment', "status = 'CONFIRMED'"));
        self::assertSame('CLOSED', self::at(self::json($this->call('GET', '/api/admin/free-hours?serviceId=svc&date=2026-08-10')), 'days.2026-08-10.state'));
    }

    public function testCancelsOnlyThePeopleChosen(): void
    {
        $this->call('POST', '/api/admin/day', self::form(['appointmentIds' => ['zoe1', 'autre'], 'closeDay' => false]));

        self::assertSame('zoe1', Sql::scalar($this->pdo, "SELECT id FROM appointment WHERE status = 'CANCELLED'"));
        self::assertSame(1, $this->rowCount('appointment', "status = 'CANCELLED'"));
        self::assertSame(0, $this->rowCount('availability_exception'));
    }

    public function testClosesWhatAPauseLeavesOpen(): void
    {
        $pause = ['type' => 'UNAVAILABLE', 'date' => '2026-08-10', 'startTime' => '10:00', 'endTime' => '11:00', 'label' => 'Pause'];
        self::assertSame(200, $this->call('POST', '/api/admin/availability-exceptions', $pause)->getStatusCode());

        self::assertSame(200, $this->call('POST', '/api/admin/day', self::form(['appointmentIds' => []]))->getStatusCode());
        self::assertSame(2, $this->rowCount('availability_exception', "type = 'UNAVAILABLE'"));
        // Une seconde fois : tout est déjà fermé.
        $this->call('POST', '/api/admin/day', self::form(['appointmentIds' => []]));
        self::assertSame(2, $this->rowCount('availability_exception'));

        // Retirer la pause ne rouvre pas son heure.
        $groupId = Sql::scalar($this->pdo, "SELECT groupId FROM availability_exception WHERE label = 'Pause'");
        self::assertIsString($groupId);
        self::assertSame(200, $this->call('DELETE', "/api/admin/availability-exception-groups/{$groupId}")->getStatusCode());
        self::assertSame('CLOSED', self::at(self::json($this->call('GET', '/api/admin/free-hours?serviceId=svc&date=2026-08-10')), 'days.2026-08-10.state'));
    }

    public function testWritesWithoutCancelling(): void
    {
        self::assertSame(400, $this->call('POST', '/api/admin/day', self::form(['action' => 'write', 'message' => '  ']))->getStatusCode());

        $body = self::json($this->call('POST', '/api/admin/day', self::form(['action' => 'write', 'message' => 'Parking fermé.'])));
        self::assertSame('Un e-mail part.', self::at($body, 'message'));
        self::assertSame(['day-message:2:Parking fermé.', 'day-message:1:Parking fermé.'], $this->notifier->sent);
        self::assertSame(0, $this->rowCount('appointment', "status = 'CANCELLED'"));
        self::assertSame(0, $this->rowCount('availability_exception'));
    }

    public function testAPauseFitsInsideAnExceptionalOpening(): void
    {
        $opening = ['type' => 'AVAILABLE', 'date' => '2026-08-15', 'startTime' => '08:00', 'endTime' => '12:00'];
        self::assertSame(200, $this->call('POST', '/api/admin/availability-exceptions', $opening)->getStatusCode());
        $pause = ['type' => 'UNAVAILABLE', 'date' => '2026-08-15', 'startTime' => '09:00', 'endTime' => '10:00'];
        self::assertSame(200, $this->call('POST', '/api/admin/availability-exceptions', $pause)->getStatusCode());
        self::assertSame('already-closed', self::at(self::json($this->call('POST', '/api/admin/availability-exceptions', $pause)), 'error'));
    }
}
