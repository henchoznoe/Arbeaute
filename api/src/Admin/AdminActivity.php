<?php

declare(strict_types=1);

namespace Arbeaute\Admin;

use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use Arbeaute\Reservation\LocalTime;
use PDO;

/**
 * Port de `lib/admin/activity.ts` : le fil « Activité », qui réunit le journal
 * (`audit_event`) et l'activité des rendez-vous (`appointment_activity`).
 *
 * Une réservation écrit les deux : l'événement du journal porte depuis peu
 * `after.activityId`, qui les relie. Les lignes plus anciennes, importées de
 * PostgreSQL, sont appariées comme avant : même rendez-vous, même action, mêmes
 * heures, l'activité précédant le journal de moins d'une minute, et la paire
 * réciproquement la plus proche.
 *
 * L'API renvoie les lignes et ce qu'il faut pour les nommer ; la mise en mots
 * reste dans `src/lib/admin/activity.ts`, reprise telle quelle.
 */
final class AdminActivity
{
    public const int PAGE_SIZE = 20;

    public const array TOPICS = [
        'all' => [],
        'appointments' => ['APPOINTMENT'],
        'requests' => ['APPOINTMENT_REQUEST'],
        'customers' => ['CUSTOMER'],
        'services' => ['SERVICE', 'SERVICE_CATEGORY'],
        'settings' => ['WEEKLY_AVAILABILITY', 'AVAILABILITY_EXCEPTION', 'BOOKING_SETTINGS', 'AGENDA_SETTINGS'],
    ];

    private const string ISO = "CONCAT(DATE_FORMAT(%1\$s, '%%Y-%%m-%%dT%%H:%%i:%%s.'), LPAD(FLOOR(MICROSECOND(%1\$s) / 1000), 3, '0'), 'Z')";

    /** @return array{rows: list<array<string, mixed>>, page: int, totalPages: int, totalCount: int} */
    public static function page(PDO $pdo, string $topic, int $requestedPage): array
    {
        $entities = self::TOPICS[$topic] ?? [];
        $filter = $entities === [] ? '' : ' WHERE entityType IN (' . implode(', ', array_fill(0, count($entities), '?')) . ')';
        $totalCount = Sql::int($pdo, self::rowsSql() . ' SELECT COUNT(*) FROM activity_rows' . $filter, $entities);
        $totalPages = max(1, (int) ceil($totalCount / self::PAGE_SIZE));
        $page = min(max(1, $requestedPage), $totalPages);
        $rows = Sql::rows(
            $pdo,
            self::rowsSql() . ' SELECT id, auditId, activityId, createdAt FROM activity_rows' . $filter . ' ORDER BY createdAt DESC, id DESC LIMIT ' . self::PAGE_SIZE . ' OFFSET ' . (($page - 1) * self::PAGE_SIZE),
            $entities,
        );

        return ['rows' => self::hydrate($pdo, $rows), 'page' => $page, 'totalPages' => $totalPages, 'totalCount' => $totalCount];
    }

    private static function rowsSql(): string
    {
        $activityId = "JSON_VALUE(e.changes, '$.after.activityId')";
        $startsAt = sprintf(self::ISO, 'a.appointmentStartsAt');
        $previous = sprintf(self::ISO, 'a.previousAppointmentStartsAt');
        $preference = "CASE WHEN {$activityId} = a.id THEN 0 ELSE 1 END, ABS(TIMESTAMPDIFF(MICROSECOND, a.createdAt, e.createdAt))";

        return "WITH candidates AS (
            SELECT e.id AS auditId, a.id AS activityId,
              ROW_NUMBER() OVER (PARTITION BY e.id ORDER BY {$preference}, a.id) AS auditRank,
              ROW_NUMBER() OVER (PARTITION BY a.id ORDER BY {$preference}, e.id) AS activityRank
            FROM audit_event e JOIN appointment_activity a ON (
              {$activityId} = a.id
              OR ({$activityId} IS NULL
                AND a.createdAt <= e.createdAt AND a.createdAt >= e.createdAt - INTERVAL 1 MINUTE
                AND (
                  (e.entityType = 'APPOINTMENT' AND e.actorType = 'CUSTOMER' AND e.entityId = a.appointmentId AND CAST(e.action AS CHAR) = CAST(a.type AS CHAR)
                    AND (JSON_VALUE(e.changes, '$.after.startsAt') IS NULL OR JSON_VALUE(e.changes, '$.after.startsAt') = {$startsAt})
                    AND (a.type <> 'RESCHEDULED' OR JSON_VALUE(e.changes, '$.before.startsAt') = {$previous}))
                  OR (e.entityType = 'APPOINTMENT_REQUEST' AND e.action = 'ACCEPTED' AND a.type = 'CREATED'
                    AND (EXISTS (SELECT 1 FROM appointment_request r WHERE r.id = e.entityId AND r.appointmentId = a.appointmentId)
                      OR (NOT EXISTS (SELECT 1 FROM appointment_request r WHERE r.id = e.entityId)
                        AND e.entityLabel = a.serviceNameSnapshot
                        AND JSON_VALUE(e.changes, '$.after.requestedStartsAt') = {$startsAt})))
                )
              )
            )
          ), matched AS (
            SELECT auditId, activityId FROM candidates WHERE auditRank = 1 AND activityRank = 1
          ), activity_rows AS (
            SELECT CONCAT('audit:', e.id) AS id, e.id AS auditId,
              (SELECT MIN(m.activityId) FROM matched m WHERE m.auditId = e.id) AS activityId, e.createdAt, CAST(e.entityType AS CHAR) AS entityType
            FROM audit_event e
            UNION ALL
            SELECT CONCAT('activity:', a.id), NULL, a.id, a.createdAt, 'APPOINTMENT'
            FROM appointment_activity a WHERE NOT EXISTS (SELECT 1 FROM matched m WHERE m.activityId = a.id)
          )";
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private static function hydrate(PDO $pdo, array $rows): array
    {
        if ($rows === []) {
            return [];
        }
        $events = self::byId(self::fetch($pdo, 'SELECT id, actorType, entityType, entityId, entityLabel, action, changes FROM audit_event', array_filter(array_map(static fn (array $row): ?string => Row::nullableString($row, 'auditId'), $rows))));
        $activities = self::byId(self::fetch($pdo, 'SELECT id, type, appointmentId, customerFirstNameSnapshot, customerLastNameSnapshot, serviceNameSnapshot, appointmentStartsAt, previousAppointmentStartsAt FROM appointment_activity', array_filter(array_map(static fn (array $row): ?string => Row::nullableString($row, 'activityId'), $rows))));
        $idsFor = static fn (string $entity): array => array_values(array_map(
            static fn (array $event): string => Row::string($event, 'entityId'),
            array_filter($events, static fn (array $event): bool => Row::string($event, 'entityType') === $entity),
        ));
        $requests = self::byId(self::fetch($pdo, 'SELECT r.id, r.appointmentId, r.requestedStartsAt, c.firstName, c.lastName FROM appointment_request r JOIN customer c ON c.id = r.customerId', $idsFor('APPOINTMENT_REQUEST'), 'r.id'));
        $customers = self::byId(self::fetch($pdo, 'SELECT id, firstName, lastName FROM customer', $idsFor('CUSTOMER')));
        $services = self::byId(self::fetch($pdo, 'SELECT id FROM service', $idsFor('SERVICE')));
        $appointmentIds = [
            ...$idsFor('APPOINTMENT'),
            ...array_filter(array_map(static fn (array $activity): ?string => Row::nullableString($activity, 'appointmentId'), $activities)),
            ...array_filter(array_map(static fn (array $request): ?string => Row::nullableString($request, 'appointmentId'), $requests)),
        ];
        $appointments = self::byId(self::fetch($pdo, 'SELECT a.id, a.customerFirstName, a.customerLastName, c.name AS categoryName FROM appointment a LEFT JOIN service s ON s.id = a.serviceId LEFT JOIN service_category c ON c.id = s.categoryId', $appointmentIds, 'a.id'));

        $name = static fn (?string $first, ?string $last): string => trim(implode(' ', array_filter([$first, $last])));
        $iso = static fn (?string $value): ?string => $value === null ? null : LocalTime::toIso(LocalTime::fromDatabase($value));

        return array_map(static function (array $row) use ($events, $activities, $requests, $customers, $services, $appointments, $name, $iso): array {
            $event = $events[Row::nullableString($row, 'auditId') ?? ''] ?? null;
            $activity = $activities[Row::nullableString($row, 'activityId') ?? ''] ?? null;
            $entityType = $event === null ? null : Row::string($event, 'entityType');
            $entityId = $event === null ? null : Row::string($event, 'entityId');
            $request = $entityType === 'APPOINTMENT_REQUEST' ? ($requests[(string) $entityId] ?? null) : null;
            $appointmentId = $entityType === 'APPOINTMENT' ? $entityId : ($request === null ? null : Row::nullableString($request, 'appointmentId')) ?? ($activity === null ? null : Row::nullableString($activity, 'appointmentId'));
            $appointment = $appointments[$appointmentId ?? ''] ?? null;
            $customer = $entityType === 'CUSTOMER' ? ($customers[(string) $entityId] ?? null) : null;
            $changes = $event === null ? null : json_decode((string) Row::nullableString($event, 'changes'), true);

            return [
                'id' => Row::string($row, 'id'),
                'createdAt' => $iso(Row::string($row, 'createdAt')),
                'event' => $event === null ? null : [
                    'actorType' => Row::string($event, 'actorType'),
                    'entityType' => $entityType,
                    'entityId' => $entityId,
                    'entityLabel' => Row::nullableString($event, 'entityLabel'),
                    'action' => Row::string($event, 'action'),
                    'changes' => is_array($changes) ? $changes : null,
                ],
                'activity' => $activity === null ? null : [
                    'type' => Row::string($activity, 'type'),
                    'name' => $name(Row::nullableString($activity, 'customerFirstNameSnapshot'), Row::nullableString($activity, 'customerLastNameSnapshot')),
                    'serviceName' => Row::string($activity, 'serviceNameSnapshot'),
                    'startsAt' => $iso(Row::string($activity, 'appointmentStartsAt')),
                    'previousStartsAt' => $iso(Row::nullableString($activity, 'previousAppointmentStartsAt')),
                ],
                'request' => $request === null ? null : [
                    'name' => $name(Row::nullableString($request, 'firstName'), Row::nullableString($request, 'lastName')),
                    'requestedStartsAt' => $iso(Row::string($request, 'requestedStartsAt')),
                ],
                'appointment' => $appointment === null ? null : [
                    'id' => Row::string($appointment, 'id'),
                    'name' => $name(Row::nullableString($appointment, 'customerFirstName'), Row::nullableString($appointment, 'customerLastName')),
                    'categoryName' => Row::nullableString($appointment, 'categoryName'),
                ],
                'customer' => $customer === null ? null : ['name' => $name(Row::nullableString($customer, 'firstName'), Row::nullableString($customer, 'lastName'))],
                'serviceExists' => $entityType === 'SERVICE' && isset($services[(string) $entityId]),
            ];
        }, $rows);
    }

    /**
     * @param array<mixed> $ids
     * @return list<array<string, mixed>>
     */
    private static function fetch(PDO $pdo, string $select, array $ids, string $column = 'id'): array
    {
        $ids = array_values(array_unique(array_filter($ids, 'is_string')));
        if ($ids === []) {
            return [];
        }

        return Sql::rows($pdo, "{$select} WHERE {$column} IN (" . implode(', ', array_fill(0, count($ids), '?')) . ')', $ids);
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return array<string, array<string, mixed>>
     */
    private static function byId(array $rows): array
    {
        $indexed = [];
        foreach ($rows as $row) {
            $indexed[Row::string($row, 'id')] = $row;
        }

        return $indexed;
    }
}
