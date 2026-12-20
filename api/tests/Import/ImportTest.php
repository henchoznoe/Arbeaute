<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Import;

use Arbeaute\Database\Sql;
use Arbeaute\Import\ImportApply;
use Arbeaute\Import\ImportChecks;
use Arbeaute\Import\NeonExport;
use Arbeaute\Tests\Database\DatabaseTestCase;
use RuntimeException;

/** L'import de Neon : conversion des valeurs, ordre de chargement, contrôles. */
final class ImportTest extends DatabaseTestCase
{
    public function testConvertsPostgresValuesForMariadb(): void
    {
        self::assertSame(1, NeonExport::convert(true, 'boolean'));
        self::assertSame(0, NeonExport::convert('f', 'boolean'));
        self::assertSame('2026-08-10 06:00:00.123', NeonExport::convert('2026-08-10 08:00:00.123+02', 'timestamp with time zone'));
        self::assertSame('2026-08-10 06:00:00.000', NeonExport::convert('2026-08-10 06:00:00+00', 'timestamp with time zone'));
        self::assertSame('[1,2,0]', NeonExport::convert('{1,2,0}', 'ARRAY'));
        self::assertSame('{"before":{}}', NeonExport::convert('{"before":{}}', 'jsonb'));
        self::assertSame(9000, NeonExport::convert(9000, 'integer'));
        self::assertNull(NeonExport::convert(null, 'text'));
    }

    public function testLoadsACancelledPackageWithItsSessionsAndChecksEverything(): void
    {
        $data = self::data();
        $report = ImportChecks::compute($data['tables']);
        self::assertSame(1, $report['checks']['packagesCANCELLED']);

        $actual = (new ImportApply($this->pdo))->run($data, $report, replace: true);
        self::assertSame($report, $actual);
        // Le forfait a retrouvé son statut après le chargement de sa séance.
        self::assertSame(['CANCELLED', '2026-08-20 10:00:00.000'], array_values(Sql::rows($this->pdo, "SELECT status, cancelledAt FROM customer_package WHERE id = 'cp'")[0] ?? []));
        self::assertSame('[1,2]', Sql::scalar($this->pdo, "SELECT visibleDays FROM agenda_settings WHERE id = 'default'"));
        self::assertSame(1, $this->rowCount('site_publication', 'requestedAt IS NOT NULL'));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("La table service n'est pas vide");
        (new ImportApply($this->pdo))->run($data, $report, replace: false);
    }

    public function testRollsBackOnAMismatchOrAMissingReference(): void
    {
        $data = self::data();
        $report = ImportChecks::compute($data['tables']);
        $wrong = $report;
        $wrong['checks']['appointmentPriceCents'] = 1;
        try {
            (new ImportApply($this->pdo))->run($data, $wrong, replace: true);
            self::fail('Un écart aurait dû tout annuler.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('checks.appointmentPriceCents : attendu 1, trouvé 9000', $exception->getMessage());
        }
        self::assertSame(0, $this->rowCount('appointment'));
        self::assertSame(0, $this->rowCount('service'));

        // Un soin rangé dans un groupe absent : refusé, même clés désactivées.
        $orphan = self::data();
        $orphan['tables']['service']['rows'][0][2] = 'groupe-disparu';
        /** @var array{tables: array<string, array{columns: list<string>, rows: list<list<bool|float|int|string|null>>}>} $orphan */
        $this->expectExceptionMessageMatches('/service\.categoryId ne trouvent pas leur service_category/');
        (new ImportApply($this->pdo))->run($orphan, ImportChecks::compute($orphan['tables']), replace: true);
    }

    /** @return array{tables: array<string, array{columns: list<string>, rows: list<list<bool|float|int|string|null>>}>} */
    private static function data(): array
    {
        $empty = static fn (array $columns): array => ['columns' => $columns, 'rows' => []];
        $tables = array_fill_keys(NeonExport::TABLES, null);
        $tables = array_map(static fn (): array => ['columns' => ['id'], 'rows' => []], $tables);

        /** @phpstan-ignore return.type */
        return ['tables' => [
            ...$tables,
            'service_category' => ['columns' => ['id', 'slug', 'name'], 'rows' => [['cat', 'visage', 'Visage']]],
            'service' => ['columns' => ['id', 'slug', 'categoryId', 'name', 'durationMinutes', 'priceCents'], 'rows' => [['svc', 'soin', 'cat', 'Soin', 30, 9000]]],
            'booking_settings' => ['columns' => ['id', 'minBookingNoticeHours'], 'rows' => [['default', 24]]],
            'agenda_settings' => ['columns' => ['id', 'visibleDays'], 'rows' => [['default', '[1,2]']]],
            'customer' => ['columns' => ['id', 'lastName', 'email', 'emailNormalized', 'phone', 'phoneNormalized', 'searchName'], 'rows' => [['cus', 'Dupont', 'a@example.ch', 'a@example.ch', '079', '+4179', 'dupont']]],
            'customer_package' => ['columns' => ['id', 'customerId', 'packageNameSnapshot', 'packagePriceCents', 'sessionCountSnapshot', 'validityMonthsSnapshot', 'installmentCount', 'status', 'revenueAppointmentId', 'cancelledAt', 'validityStartsAt'], 'rows' => [['cp', 'cus', 'Forfait', 40_000, 5, 12, 1, 'CANCELLED', 'rdv', '2026-08-20 10:00:00.000', '2026-08-10 06:00:00.000']]],
            'customer_package_service' => ['columns' => ['customerPackageId', 'serviceId'], 'rows' => [['cp', 'svc']]],
            'appointment' => ['columns' => ['id', 'serviceId', 'customerId', 'serviceNameSnapshot', 'servicePriceCents', 'serviceDurationMinutes', 'startsAt', 'endsAt', 'occupiedStartsAt', 'occupiedEndsAt', 'customerLastName', 'customerSearchName', 'status', 'source'], 'rows' => [['rdv', 'svc', 'cus', 'Soin', 9000, 30, '2026-08-10 06:00:00.000', '2026-08-10 06:30:00.000', '2026-08-10 06:00:00.000', '2026-08-10 06:30:00.000', 'Dupont', 'dupont', 'COMPLETED', 'PUBLIC']]],
            'package_session' => ['columns' => ['id', 'customerPackageId', 'appointmentId', 'creditState'], 'rows' => [['ps', 'cp', 'rdv', 'COUNTED']]],
            'audit_event' => ['columns' => ['id', 'actorType', 'actorId', 'entityType', 'entityId', 'action', 'changes'], 'rows' => [['aud', 'ADMIN', 'admin', 'SERVICE', 'svc', 'CREATED', '{"before":{},"after":{}}']]],
            'package' => $empty(['id']),
        ]];
    }
}
