<?php

declare(strict_types=1);

namespace Arbeaute\Reservation;

use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use DateTimeImmutable;
use PDO;

final readonly class LateRequest
{
    public function __construct(
        public string $id,
        public string $serviceId,
        public string $customerId,
        public DateTimeImmutable $requestedStartsAt,
        public string $serviceName,
        public ?string $categoryName,
        public int $priceCents,
        public int $durationMinutes,
        public int $preparationMinutes,
        public int $cleanupMinutes,
        public ?string $comment,
        public bool $hasRealdeals,
        public ?string $realdealsValidUntil,
        public string $status,
        public ?string $declineReason,
        public ?string $appointmentId,
    ) {
    }

    public static function find(PDO $pdo, string $id, bool $forUpdate = false): ?self
    {
        $row = Sql::rows(
            $pdo,
            'SELECT r.*, c.name AS categoryName FROM appointment_request r
               JOIN service s ON s.id = r.serviceId
               LEFT JOIN service_category c ON c.id = s.categoryId
              WHERE r.id = ?' . ($forUpdate ? ' FOR UPDATE' : ''),
            [$id],
        )[0] ?? null;

        return $row === null ? null : self::fromRow($row);
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            Row::string($row, 'id'),
            Row::string($row, 'serviceId'),
            Row::string($row, 'customerId'),
            LocalTime::fromDatabase(Row::string($row, 'requestedStartsAt')),
            Row::string($row, 'serviceNameSnapshot'),
            Row::nullableString($row, 'categoryName'),
            Row::int($row, 'servicePriceCents'),
            Row::int($row, 'serviceDurationMinutes'),
            Row::int($row, 'preparationMinutes'),
            Row::int($row, 'cleanupMinutes'),
            Row::nullableString($row, 'comment'),
            Row::bool($row, 'hasRealdeals'),
            Row::nullableString($row, 'realdealsValidUntil'),
            Row::string($row, 'status'),
            Row::nullableString($row, 'declineReason'),
            Row::nullableString($row, 'appointmentId'),
        );
    }

    /**
     * Une demande dont l'heure est passée sans réponse est périmée d'elle-même.
     * Rien ne la balaie : l'état se déduit à la lecture.
     */
    public function isExpired(DateTimeImmutable $now): bool
    {
        return $this->status === 'PENDING' && $this->requestedStartsAt <= $now;
    }
}
