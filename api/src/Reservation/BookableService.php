<?php

declare(strict_types=1);

namespace Arbeaute\Reservation;

use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use Arbeaute\Reservation\Availability\ServiceTimings;
use PDO;

/** Le soin tel qu'il se réserve : ce qu'on recopie dans le rendez-vous. */
final readonly class BookableService
{
    public function __construct(
        public string $id,
        public string $name,
        public ?string $categoryName,
        public int $priceCents,
        public int $durationMinutes,
        public int $preparationMinutes,
        public int $cleanupMinutes,
        public ?string $realdealsValidUntil,
    ) {
    }

    /**
     * Un bon Realdeals ouvre un soin masqué tant que son groupe est actif ;
     * sans bon, le soin doit être visible. L'échéance du bon se vérifie à part,
     * sur la date choisie.
     */
    public static function find(PDO $pdo, string $serviceId, bool $withRealdeals): ?self
    {
        $condition = $withRealdeals ? 'c.isActive = 1' : 's.isVisible = 1';
        $row = Sql::rows(
            $pdo,
            "SELECT s.id, s.name, c.name AS categoryName, s.priceCents, s.durationMinutes, s.preparationMinutes, s.cleanupMinutes, s.realdealsValidUntil
               FROM service s LEFT JOIN service_category c ON c.id = s.categoryId
              WHERE s.id = ? AND s.isBookable = 1 AND s.isArchived = 0 AND {$condition}",
            [$serviceId],
        )[0] ?? null;

        return $row === null ? null : new self(
            Row::string($row, 'id'),
            Row::string($row, 'name'),
            Row::nullableString($row, 'categoryName'),
            Row::int($row, 'priceCents'),
            Row::int($row, 'durationMinutes'),
            Row::int($row, 'preparationMinutes'),
            Row::int($row, 'cleanupMinutes'),
            Row::nullableString($row, 'realdealsValidUntil'),
        );
    }

    public function timings(): ServiceTimings
    {
        return new ServiceTimings($this->durationMinutes, $this->preparationMinutes, $this->cleanupMinutes);
    }
}
