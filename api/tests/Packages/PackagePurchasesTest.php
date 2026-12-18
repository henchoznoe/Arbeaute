<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Packages;

use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use Arbeaute\Packages\CustomerPackages;
use Arbeaute\Packages\PackagePurchaseException;
use Arbeaute\Packages\PackagePurchases;
use Arbeaute\Reservation\Appointments;
use Arbeaute\Reservation\LocalTime;
use Arbeaute\Tests\Database\DatabaseTestCase;
use DateTimeImmutable;

/**
 * Ports de `purchase.test.ts`, `milestones.test.ts` et
 * `customer-packages.test.ts`, contre MariaDB et ses triggers.
 */
final class PackagePurchasesTest extends DatabaseTestCase
{
    private PackagePurchases $purchases;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bookableInstitute();
        $this->insert('package', ['id' => 'pkg', 'slug' => 'cure', 'name' => 'Cure éclat', 'priceCents' => 30000, 'sessionCount' => 2, 'validityMonths' => 12]);
        $this->insert('package_service', ['packageId' => 'pkg', 'serviceId' => 'svc']);
        $this->service('other', ['categoryId' => 'cat', 'durationMinutes' => 30]);
        $this->purchases = new PackagePurchases($this->pdo);
    }

    private static function at(string $iso): DateTimeImmutable
    {
        return new DateTimeImmutable($iso);
    }

    private static function now(): DateTimeImmutable
    {
        return self::at('2026-08-09T00:00:00.000Z');
    }

    /** @return array{packageId: string, serviceId: string, startsAt: DateTimeImmutable, installmentCount: int, firstName: ?string, lastName: string, email: string, phone: string, comment: ?string} */
    private static function purchase(string $serviceId = 'svc', string $startsAt = '2026-08-10T06:00:00.000Z'): array
    {
        return ['packageId' => 'pkg', 'serviceId' => $serviceId, 'startsAt' => self::at($startsAt), 'installmentCount' => 3, 'firstName' => 'Léa', 'lastName' => 'Müller', 'email' => 'lea@example.ch', 'phone' => '079 123 45 67', 'comment' => null];
    }

    private function expectPurchaseError(string $reason, callable $work): void
    {
        try {
            $work();
            self::fail("{$reason} attendu.");
        } catch (PackagePurchaseException $exception) {
            self::assertSame($reason, $exception->reason);
        }
    }

    public function testCreatesTheSaleItsFrozenCopyAndTheFirstAppointmentAtomically(): void
    {
        $result = $this->purchases->purchaseWithFirstAppointment(self::purchase(), self::now());

        $sold = Sql::rows($this->pdo, 'SELECT * FROM customer_package WHERE id = ?', [$result['customerPackageId']])[0] ?? [];
        self::assertSame(['Cure éclat', 30000, 2, 3], [Row::string($sold, 'packageNameSnapshot'), Row::int($sold, 'packagePriceCents'), Row::int($sold, 'sessionCountSnapshot'), Row::int($sold, 'installmentCount')]);
        self::assertSame($result['appointment']->id, Row::nullableString($sold, 'revenueAppointmentId'));
        self::assertSame('2026-08-10 06:00:00.000', Row::nullableString($sold, 'validityStartsAt'));
        self::assertSame(1, $this->rowCount('package_session'));
        self::assertSame(1, $this->rowCount('customer_package_service'));

        // Modifier l'offre ne change pas la promesse déjà faite.
        $this->pdo->exec("UPDATE package SET priceCents = 99900, sessionCount = 10 WHERE id = 'pkg'");
        self::assertSame(30000, CustomerPackages::bookable($this->pdo, $result['customer']->id, self::now())[0]['priceCents']);
    }

    public function testRefusesACareThatIsNotIncludedOrAHiddenOffer(): void
    {
        $this->expectPurchaseError('SERVICE_NOT_ALLOWED', fn () => $this->purchases->purchaseWithFirstAppointment(self::purchase('other'), self::now()));

        $this->pdo->exec("UPDATE package SET isVisible = 0 WHERE id = 'pkg'");
        $this->expectPurchaseError('PACKAGE_UNAVAILABLE', fn () => $this->purchases->purchaseWithFirstAppointment(self::purchase(), self::now()));
        self::assertSame(0, $this->rowCount('appointment'));
    }

    public function testRefusesLastMinuteRequestSlots(): void
    {
        $this->settings(['lateRequestsEnabled' => 1]);

        $this->expectPurchaseError('SLOT_UNAVAILABLE', fn () => $this->purchases->purchaseWithFirstAppointment(self::purchase(startsAt: '2026-08-10T08:00:00.000Z'), self::at('2026-08-10T04:00:00.000Z')));
    }

    public function testBooksAndDeductsASessionThenRefusesOnceTheCreditsAreUsed(): void
    {
        $sale = $this->purchases->purchaseWithFirstAppointment(self::purchase(), self::now());
        $session = ['customerPackageId' => $sale['customerPackageId'], 'customerId' => $sale['customer']->id, 'serviceId' => 'svc', 'comment' => null];

        $this->purchases->bookSession($session + ['startsAt' => self::at('2026-08-10T07:00:00.000Z')], self::now());
        self::assertSame(2, $this->rowCount('package_session'));
        self::assertSame([], CustomerPackages::bookable($this->pdo, $sale['customer']->id, self::now()));

        $this->expectPurchaseError('PACKAGE_UNAVAILABLE', fn () => $this->purchases->bookSession($session + ['startsAt' => self::at('2026-08-10T08:00:00.000Z')], self::now()));
    }

    public function testRefusesAPackageBelongingToSomeoneElse(): void
    {
        $sale = $this->purchases->purchaseWithFirstAppointment(self::purchase(), self::now());

        $this->expectPurchaseError('PACKAGE_UNAVAILABLE', fn () => $this->purchases->bookSession([
            'customerPackageId' => $sale['customerPackageId'], 'customerId' => 'someone-else', 'serviceId' => 'svc', 'startsAt' => self::at('2026-08-10T07:00:00.000Z'), 'comment' => null,
        ], self::now()));
    }

    public function testRefusesASessionBeyondTheValidity(): void
    {
        $sale = $this->purchases->purchaseWithFirstAppointment(self::purchase(), self::now());
        $this->pdo->exec("UPDATE customer_package SET expiresAtOverride = '2026-08-12 00:00:00' WHERE id = '{$sale['customerPackageId']}'");

        $this->expectPurchaseError('PACKAGE_UNAVAILABLE', fn () => $this->purchases->bookSession([
            'customerPackageId' => $sale['customerPackageId'], 'customerId' => $sale['customer']->id, 'serviceId' => 'svc', 'startsAt' => self::at('2026-08-17T06:00:00.000Z'), 'comment' => null,
        ], self::now()));
    }

    public function testACancelledSessionAwaitsADecisionAndKeepsItsCreditReserved(): void
    {
        $sale = $this->purchases->purchaseWithFirstAppointment(self::purchase(), self::now());

        (new Appointments($this->pdo))->cancel($sale['appointment']->id, $sale['customer']->id, self::now());

        self::assertSame(1, $this->rowCount('package_session', "creditState = 'DECISION_REQUIRED'"));
        $sold = Sql::rows($this->pdo, 'SELECT revenueAppointmentId, validityStartsAt FROM customer_package')[0] ?? [];
        // La validité reste lancée, mais le montant n'est plus porté par une séance comptée.
        self::assertNull(Row::nullableString($sold, 'revenueAppointmentId'));
        self::assertSame('2026-08-10 06:00:00.000', Row::nullableString($sold, 'validityStartsAt'));
        $bookable = CustomerPackages::bookable($this->pdo, $sale['customer']->id, self::now());
        self::assertSame([1, 1], [$bookable[0]['remainingCredits'], $bookable[0]['pendingDecisions']]);
        self::assertSame('2027-08-10T06:00:00.000Z', $bookable[0]['expiresAt']);
    }

    public function testListsOnlyPackagesWithAReservableCare(): void
    {
        $sale = $this->purchases->purchaseWithFirstAppointment(self::purchase(), self::now());

        $this->pdo->exec("UPDATE service SET isVisible = 0 WHERE id = 'svc'");
        self::assertSame([], CustomerPackages::bookable($this->pdo, $sale['customer']->id, self::now()));

        $this->pdo->exec("UPDATE service SET isVisible = 1 WHERE id = 'svc'");
        $visible = CustomerPackages::bookable($this->pdo, $sale['customer']->id, self::now());
        self::assertSame([['id' => 'svc', 'name' => 'Soin éclat', 'durationMinutes' => 30, 'categoryName' => 'Visage']], $visible[0]['services'] ?? null);
        self::assertSame([], CustomerPackages::bookable($this->pdo, $sale['customer']->id, LocalTime::addMonths(self::at('2026-08-10T06:00:01.000Z'), 12)));
    }
}
