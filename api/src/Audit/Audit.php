<?php

declare(strict_types=1);

namespace Arbeaute\Audit;

use Arbeaute\Database\Sql;
use Arbeaute\Reservation\LocalTime;
use Arbeaute\Support\Id;
use DateTimeImmutable;
use PDO;

/** Port de `lib/admin/audit.ts` : l'historique, en ajout seul. */
final class Audit
{
    /**
     * @param array<string, scalar|null>|null $before
     * @param array<string, scalar|null>|null $after
     */
    public static function write(
        PDO $pdo,
        string $actorType,
        string $actorId,
        string $entityType,
        string $entityId,
        string $action,
        ?string $entityLabel = null,
        ?array $before = null,
        ?array $after = null,
    ): string {
        $id = Id::generate();
        $changes = $before === null && $after === null
            ? null
            : json_encode(['before' => (object) ($before ?? []), 'after' => (object) ($after ?? [])], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        Sql::run(
            $pdo,
            'INSERT INTO audit_event (id, actorType, actorId, entityType, entityId, entityLabel, action, changes) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$id, $actorType, $actorId, $entityType, $entityId, $entityLabel, $action, $changes],
        );

        return $id;
    }

    /**
     * Les soins d'une visite changés d'un geste forment une seule ligne à
     * l'écran : les suivants désignent celle du premier.
     *
     * @return array<string, string>
     */
    public static function group(?string $firstAuditId): array
    {
        return $firstAuditId === null ? [] : ['groupedWith' => $firstAuditId];
    }

    /**
     * Le contexte historique d'un rendez-vous, sans aucune coordonnée personnelle.
     *
     * @return array<string, scalar>
     */
    public static function appointmentValues(
        DateTimeImmutable $startsAt,
        ?DateTimeImmutable $endsAt = null,
        ?string $serviceName = null,
        ?int $durationMinutes = null,
        ?int $priceCents = null,
        bool $hasRealdeals = false,
    ): array {
        $values = ['startsAt' => LocalTime::toIso($startsAt)];
        if ($endsAt !== null) {
            $values['endsAt'] = LocalTime::toIso($endsAt);
        }
        if ($serviceName !== null && $serviceName !== '') {
            $values['serviceName'] = $serviceName;
        }
        if ($durationMinutes !== null) {
            $values['durationMinutes'] = $durationMinutes;
        }
        if ($hasRealdeals) {
            $values['hasRealdeals'] = true;
        }
        if ($priceCents !== null) {
            $values['priceCents'] = $priceCents;
        }

        return $values;
    }
}
