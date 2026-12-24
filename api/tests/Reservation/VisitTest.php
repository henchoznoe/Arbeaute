<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Reservation;

use Arbeaute\Reservation\Appointment;
use Arbeaute\Reservation\AppointmentWriter;
use Arbeaute\Reservation\Availability\ServiceTimings;
use Arbeaute\Reservation\Realdeals;
use Arbeaute\Reservation\Visit;
use Arbeaute\Tests\Database\DatabaseTestCase;
use DateTimeImmutable;

final class VisitTest extends DatabaseTestCase
{
    public function testAddsServicesWithTheirBuffersBetweenThem(): void
    {
        $services = [new ServiceTimings(30, 0, 5), new ServiceTimings(60, 10, 15)];
        self::assertEquals(new ServiceTimings(105, 0, 15), Visit::timings($services));
        self::assertSame([0, 45], Visit::offsets($services));
    }

    public function testWritesLaterMovesLastFirstThenEarlierOnesInOrder(): void
    {
        $at = static fn (string $time): DateTimeImmutable => new DateTimeImmutable("2026-08-10T{$time}:00Z");
        self::assertSame([1, 0], Visit::writeOrder([['from' => $at('06:00'), 'to' => $at('06:15')], ['from' => $at('06:30'), 'to' => $at('06:45')]]));
        self::assertSame([0, 1], Visit::writeOrder([['from' => $at('06:15'), 'to' => $at('06:00')], ['from' => $at('06:45'), 'to' => $at('06:30')]]));
        // Resserrement : le premier recule, le dernier avance.
        self::assertSame([0, 1], Visit::writeOrder([['from' => $at('06:00'), 'to' => $at('06:15')], ['from' => $at('07:30'), 'to' => $at('06:45')]]));
    }

    public function testMembersAreTheConfirmedServicesOfTheVisit(): void
    {
        $this->bookableInstitute();
        $this->appointment('b', '2026-08-10 06:30:00.000', '2026-08-10 07:00:00.000', ['visitId' => 'v']);
        $this->appointment('a', '2026-08-10 06:00:00.000', '2026-08-10 06:30:00.000', ['visitId' => 'v']);
        $this->appointment('x', '2026-08-10 07:00:00.000', '2026-08-10 07:30:00.000', ['visitId' => 'v', 'status' => 'CANCELLED']);
        $this->appointment('seul', '2026-08-10 08:00:00.000', '2026-08-10 08:30:00.000');
        $ids = fn (string $id): array => array_column(Visit::members($this->pdo, $this->find($id)), 'id');
        self::assertSame(['a', 'b'], $ids('b'));
        self::assertSame(['seul'], $ids('seul'));
    }

    public function testInsertConfirmedKeepsTheLinksThroughACopy(): void
    {
        $this->bookableInstitute();
        $id = AppointmentWriter::insertConfirmed($this->pdo, [
            'serviceId' => 'svc', 'customerId' => $this->customer(), 'serviceName' => 'Soin', 'priceCents' => 9000,
            'durationMinutes' => 30, 'preparationMinutes' => 0, 'cleanupMinutes' => 0,
            'createdAt' => new DateTimeImmutable('2026-08-01T06:00:00Z'), 'startsAt' => new DateTimeImmutable('2026-08-10T06:00:00Z'), 'firstName' => null, 'lastName' => 'Dupont',
            'email' => 'cliente@example.ch', 'phone' => '079 000 00 00', 'comment' => null,
            'visitId' => 'v', 'bookingId' => 'r',
        ]);

        $copy = $this->find($id)->withPreviousStartsAt(new DateTimeImmutable('2026-08-10T07:00:00Z'));
        self::assertSame(['v', 'r'], [$copy->visitId, $copy->bookingId]);
        self::assertNotNull($copy->previousStartsAt);
    }

    public function testPriceLabel(): void
    {
        $this->bookableInstitute();
        $this->appointment('a', '2026-08-10 06:00:00.000', '2026-08-10 06:30:00.000', ['visitId' => 'v']);
        $this->appointment('b', '2026-08-10 06:30:00.000', '2026-08-10 07:00:00.000', ['visitId' => 'v']);
        $label = function (): string {
            $members = Visit::members($this->pdo, $this->find('a'));
            self::assertNotEmpty($members);

            return Visit::priceLabel($members);
        };

        self::assertSame("180\u{00A0}CHF", $label());
        $this->pdo->exec("UPDATE appointment SET hasRealdeals = 1 WHERE id = 'b'");
        self::assertSame("90\u{00A0}CHF, et bon Realdeals à présenter sur place", $label());
        $this->pdo->exec("UPDATE appointment SET hasRealdeals = 1 WHERE id = 'a'");
        self::assertSame(Realdeals::INSTRUCTION, $label());
    }

    private function find(string $id): Appointment
    {
        return Appointment::find($this->pdo, $id) ?? throw new \LogicException("Rendez-vous introuvable : {$id}");
    }
}
