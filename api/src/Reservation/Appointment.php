<?php

declare(strict_types=1);

namespace Arbeaute\Reservation;

use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use DateTimeImmutable;
use PDO;

/** Un rendez-vous relu après écriture, avec le nom du groupe de son soin. */
final readonly class Appointment
{
    private const int UNDO_MINUTES = 30;

    public function __construct(
        public string $id,
        public string $serviceId,
        public ?string $customerId,
        public string $serviceName,
        public ?string $categoryName,
        public int $priceCents,
        public int $durationMinutes,
        public int $preparationMinutes,
        public int $cleanupMinutes,
        public DateTimeImmutable $startsAt,
        public DateTimeImmutable $endsAt,
        public ?string $customerFirstName,
        public string $customerLastName,
        public ?string $customerEmail,
        public ?string $customerPhone,
        public ?string $comment,
        public bool $hasRealdeals,
        public ?string $realdealsValidUntil,
        public string $status,
        public DateTimeImmutable $createdAt,
        /** L'horaire d'avant un déplacement, pour que l'e-mail puisse le rappeler. */
        public ?DateTimeImmutable $previousStartsAt = null,
        public ?string $visitId = null,
        public ?string $bookingId = null,
    ) {
    }

    public static function find(PDO $pdo, string $id, bool $forUpdate = false): ?self
    {
        $row = Sql::rows(
            $pdo,
            'SELECT a.*, c.name AS categoryName FROM appointment a
               JOIN service s ON s.id = a.serviceId
               LEFT JOIN service_category c ON c.id = s.categoryId
              WHERE a.id = ?' . ($forUpdate ? ' FOR UPDATE' : ''),
            [$id],
        )[0] ?? null;

        return $row === null ? null : self::fromRow($row);
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row, ?DateTimeImmutable $previousStartsAt = null): self
    {
        return new self(
            Row::string($row, 'id'),
            Row::string($row, 'serviceId'),
            Row::nullableString($row, 'customerId'),
            Row::string($row, 'serviceNameSnapshot'),
            Row::nullableString($row, 'categoryName'),
            Row::int($row, 'servicePriceCents'),
            Row::int($row, 'serviceDurationMinutes'),
            Row::int($row, 'preparationMinutes'),
            Row::int($row, 'cleanupMinutes'),
            LocalTime::fromDatabase(Row::string($row, 'startsAt')),
            LocalTime::fromDatabase(Row::string($row, 'endsAt')),
            Row::nullableString($row, 'customerFirstName'),
            Row::string($row, 'customerLastName'),
            Row::nullableString($row, 'customerEmail'),
            Row::nullableString($row, 'customerPhone'),
            Row::nullableString($row, 'comment'),
            Row::bool($row, 'hasRealdeals'),
            Row::nullableString($row, 'realdealsValidUntil'),
            Row::string($row, 'status'),
            LocalTime::fromDatabase(Row::string($row, 'createdAt')),
            $previousStartsAt,
            Row::nullableString($row, 'visitId'),
            Row::nullableString($row, 'bookingId'),
        );
    }

    /**
     * Jusqu'à quand le client peut déplacer ou annuler lui-même : la règle des
     * 24 heures ou, pour une réservation tardive, une demi-heure pour corriger
     * une erreur.
     */
    public function customerChangeDeadline(): DateTimeImmutable
    {
        $undo = min($this->createdAt->modify(sprintf('+%d minutes', self::UNDO_MINUTES)), $this->startsAt);

        return max(LocalTime::customerChangeDeadline($this->startsAt), $undo);
    }

    public function timingsFromSnapshot(): Availability\ServiceTimings
    {
        return new Availability\ServiceTimings($this->durationMinutes, $this->preparationMinutes, $this->cleanupMinutes);
    }

    public function withPreviousStartsAt(DateTimeImmutable $previous): self
    {
        return clone($this, ['previousStartsAt' => $previous]);
    }
}
