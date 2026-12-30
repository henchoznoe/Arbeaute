<?php

declare(strict_types=1);

namespace Arbeaute\Reservation;

use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use DateTimeImmutable;
use PDO;

final readonly class LateRequest
{
    private const int ANSWER_LEAD_MINUTES = 30;

    /** `answerBy` en SQL, pour une demande `r`. */
    public const string ANSWER_BY_SQL = 'IF(r.createdAt < r.requestedStartsAt - INTERVAL ' . self::ANSWER_LEAD_MINUTES . ' MINUTE, r.requestedStartsAt - INTERVAL ' . self::ANSWER_LEAD_MINUTES . ' MINUTE, r.requestedStartsAt)';

    public function __construct(
        public string $id,
        public string $serviceId,
        public string $customerId,
        public DateTimeImmutable $requestedStartsAt,
        public string $serviceName,
        public ?string $categoryName,
        public int $priceCents,
        public int $durationMinutes,
        public ?string $comment,
        public bool $hasRealdeals,
        public ?string $realdealsValidUntil,
        public string $status,
        public ?string $declineReason,
        public ?string $appointmentId,
        public DateTimeImmutable $createdAt,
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
            Row::nullableString($row, 'comment'),
            Row::bool($row, 'hasRealdeals'),
            Row::nullableString($row, 'realdealsValidUntil'),
            Row::string($row, 'status'),
            Row::nullableString($row, 'declineReason'),
            Row::nullableString($row, 'appointmentId'),
            LocalTime::fromDatabase(Row::string($row, 'createdAt')),
        );
    }

    /**
     * Jusqu'à quand Arzu peut répondre : 30 minutes avant l'heure demandée, pour
     * que la personne le sache avant de partir. Une demande envoyée plus tard
     * encore attend jusqu'à l'heure elle-même.
     */
    public function answerBy(): DateTimeImmutable
    {
        $limit = $this->requestedStartsAt->modify('-' . self::ANSWER_LEAD_MINUTES . ' minutes');

        return $this->createdAt < $limit ? $limit : $this->requestedStartsAt;
    }

    /** Vrai dès la limite passée, sans attendre que `LateRequests::expireDue` la close. */
    public function isExpired(DateTimeImmutable $now): bool
    {
        return $this->status === 'PENDING' && $this->answerBy() <= $now;
    }
}
