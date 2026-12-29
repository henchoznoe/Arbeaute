<?php

declare(strict_types=1);

namespace Arbeaute\Admin;

use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use Arbeaute\Reservation\Customers;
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
        'packages' => ['PACKAGE', 'CUSTOMER_PACKAGE'],
        'services' => ['SERVICE', 'SERVICE_CATEGORY'],
        'settings' => ['WEEKLY_AVAILABILITY', 'AVAILABILITY_EXCEPTION', 'BOOKING_SETTINGS', 'AGENDA_SETTINGS'],
        'exports' => ['EXPORT'],
        'connections' => ['SIGN_IN'],
    ];

    /** Les lignes d'avant les deux accès (`admin`) ne sont à personne : seul « Tous » les montre. */
    public const array ACTORS = ['all' => null, 'arzu' => "actorType = 'ADMIN' AND actorId = 'arzu'", 'noe' => "actorType = 'ADMIN' AND actorId = 'noe'", 'site' => "actorType = 'CUSTOMER'"];

    private const string ISO = "CONCAT(DATE_FORMAT(%1\$s, '%%Y-%%m-%%dT%%H:%%i:%%s.'), LPAD(FLOOR(MICROSECOND(%1\$s) / 1000), 3, '0'), 'Z')";

    /**
     * @param array{topic: string, actor: string, q: string, from: ?string, to: ?string} $filters
     * @return array{rows: list<array<string, mixed>>, page: int, totalPages: int, totalCount: int}
     */
    public static function page(PDO $pdo, array $filters, int $requestedPage): array
    {
        ['sql' => $filter, 'parameters' => $parameters] = self::filterSql($filters);
        $totalCount = Sql::int($pdo, self::rowsSql() . ' SELECT COUNT(*) FROM activity_rows' . $filter, $parameters);
        $totalPages = max(1, (int) ceil($totalCount / self::PAGE_SIZE));
        $page = min(max(1, $requestedPage), $totalPages);
        $rows = Sql::rows(
            $pdo,
            self::rowsSql() . ' SELECT id, auditId, activityId, createdAt FROM activity_rows' . $filter . ' ORDER BY createdAt DESC, id DESC LIMIT ' . self::PAGE_SIZE . ' OFFSET ' . (($page - 1) * self::PAGE_SIZE),
            $parameters,
        );

        return ['rows' => self::hydrate($pdo, $rows), 'page' => $page, 'totalPages' => $totalPages, 'totalCount' => $totalCount];
    }

    /**
     * @param array{topic: string, actor: string, q: string, from: ?string, to: ?string} $filters
     * @return array{sql: string, parameters: list<string>}
     */
    private static function filterSql(array $filters): array
    {
        $conditions = [];
        $parameters = [];
        $entities = self::TOPICS[$filters['topic']] ?? [];
        if ($entities !== []) {
            $conditions[] = 'entityType IN (' . implode(', ', array_fill(0, count($entities), '?')) . ')';
            $parameters = $entities;
        }
        $actor = self::ACTORS[$filters['actor']] ?? null;
        if ($actor !== null) {
            $conditions[] = $actor;
        }
        if ($filters['from'] !== null) {
            $conditions[] = 'createdAt >= ?';
            $parameters[] = LocalTime::toDatabase(LocalTime::localDayBounds($filters['from'])['start']);
        }
        if ($filters['to'] !== null) {
            $conditions[] = 'createdAt < ?';
            $parameters[] = LocalTime::toDatabase(LocalTime::localDayBounds($filters['to'])['end']);
        }
        if ($filters['q'] !== '') {
            ['sql' => $person, 'parameters' => $personParameters] = AdminCustomers::searchCondition($filters['q']);
            // Un rendez-vous sans client lié se retrouve par le nom qu'il porte.
            $conditions[] = "((entityType = 'APPOINTMENT' AND entityId IN (SELECT a.id FROM appointment a LEFT JOIN customer c ON c.id = a.customerId
                    WHERE ({$person} AND c.id IS NOT NULL) OR (a.customerId IS NULL AND a.customerSearchName LIKE ?)))
                OR (entityType = 'APPOINTMENT_REQUEST' AND entityId IN (SELECT r.id FROM appointment_request r JOIN customer c ON c.id = r.customerId WHERE {$person}))
                OR (entityType = 'CUSTOMER_PACKAGE' AND entityId IN (SELECT p.id FROM customer_package p JOIN customer c ON c.id = p.customerId WHERE {$person}))
                OR (entityType = 'CUSTOMER' AND entityId IN (SELECT c.id FROM customer c WHERE {$person})))";
            $parameters = [
                ...$parameters,
                ...$personParameters, '%' . AdminCustomers::like(Customers::searchName(null, $filters['q'])) . '%',
                ...$personParameters, ...$personParameters, ...$personParameters,
            ];
        }

        return ['sql' => $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions), 'parameters' => $parameters];
    }

    private static function rowsSql(): string
    {
        $activityId = "JSON_VALUE(e.changes, '$.after.activityId')";
        $startsAt = sprintf(self::ISO, 'a.appointmentStartsAt');
        $previous = sprintf(self::ISO, 'a.previousAppointmentStartsAt');
        // Deux appariements, chacun sur son index : un seul `OR` comparait chaque
        // ligne du journal à chaque activité. La conversion en ASCII garde celui
        // de `a.id` utilisable.
        $linkedId = "CONVERT({$activityId} USING ascii) COLLATE ascii_bin";
        $near = "{$activityId} IS NULL AND a.createdAt <= e.createdAt AND a.createdAt >= e.createdAt - INTERVAL 1 MINUTE";

        return "WITH pairs AS (
            SELECT e.id AS auditId, a.id AS activityId, 0 AS preference, 0 AS distance
              FROM audit_event e JOIN appointment_activity a ON a.id = {$linkedId}
            UNION ALL
            SELECT e.id, a.id, 1, ABS(TIMESTAMPDIFF(MICROSECOND, a.createdAt, e.createdAt))
              FROM audit_event e JOIN appointment_activity a ON a.appointmentId = CONVERT(e.entityId USING ascii) COLLATE ascii_bin
             WHERE {$near} AND e.entityType = 'APPOINTMENT' AND e.actorType = 'CUSTOMER' AND CAST(e.action AS CHAR) = CAST(a.type AS CHAR)
               AND (JSON_VALUE(e.changes, '$.after.startsAt') IS NULL OR JSON_VALUE(e.changes, '$.after.startsAt') = {$startsAt})
               AND (a.type <> 'RESCHEDULED' OR JSON_VALUE(e.changes, '$.before.startsAt') = {$previous})
            UNION ALL
            SELECT e.id, a.id, 1, ABS(TIMESTAMPDIFF(MICROSECOND, a.createdAt, e.createdAt))
              FROM audit_event e JOIN appointment_activity a ON a.createdAt BETWEEN e.createdAt - INTERVAL 1 MINUTE AND e.createdAt
             WHERE {$activityId} IS NULL AND e.entityType = 'APPOINTMENT_REQUEST' AND e.action = 'ACCEPTED' AND a.type = 'CREATED'
               AND (EXISTS (SELECT 1 FROM appointment_request r WHERE r.id = e.entityId AND r.appointmentId = a.appointmentId)
                 OR (NOT EXISTS (SELECT 1 FROM appointment_request r WHERE r.id = e.entityId)
                   AND e.entityLabel = a.serviceNameSnapshot
                   AND JSON_VALUE(e.changes, '$.after.requestedStartsAt') = {$startsAt}))
          ), candidates AS (
            SELECT auditId, activityId,
              ROW_NUMBER() OVER (PARTITION BY auditId ORDER BY preference, distance, activityId) AS auditRank,
              ROW_NUMBER() OVER (PARTITION BY activityId ORDER BY preference, distance, auditId) AS activityRank
            FROM pairs
          ), matched AS (
            SELECT auditId, activityId FROM candidates WHERE auditRank = 1 AND activityRank = 1
          ), activity_rows AS (
            SELECT CONCAT('audit:', e.id) AS id, e.id AS auditId,
              (SELECT MIN(m.activityId) FROM matched m WHERE m.auditId = e.id) AS activityId, e.createdAt, CAST(e.entityType AS CHAR) AS entityType,
              e.entityId, CAST(e.actorType AS CHAR) AS actorType, e.actorId
            FROM audit_event e WHERE JSON_VALUE(e.changes, '$.after.groupedWith') IS NULL
            UNION ALL
            SELECT CONCAT('activity:', a.id), NULL, a.id, a.createdAt, 'APPOINTMENT', a.appointmentId, 'CUSTOMER', ''
            FROM appointment_activity a WHERE NOT EXISTS (SELECT 1 FROM matched m WHERE m.activityId = a.id)
            UNION ALL
            -- Un essai raté n'est l'action de personne de connu.
            SELECT CONCAT('sign-in:', s.id), NULL, NULL, s.createdAt, 'SIGN_IN', s.id, IF(s.outcome = 'FAILED', 'UNKNOWN', 'ADMIN'), s.account
            FROM admin_sign_in s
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
        $events = self::byId(self::fetch($pdo, 'SELECT id, actorType, actorId, entityType, entityId, entityLabel, action, changes FROM audit_event', array_filter(array_map(static fn (array $row): ?string => Row::nullableString($row, 'auditId'), $rows))));
        $activities = self::byId(self::fetch($pdo, 'SELECT id, type, appointmentId, customerFirstNameSnapshot, customerLastNameSnapshot, serviceNameSnapshot, appointmentStartsAt, previousAppointmentStartsAt FROM appointment_activity', array_filter(array_map(static fn (array $row): ?string => Row::nullableString($row, 'activityId'), $rows))));
        $signIns = self::byId(self::fetch($pdo, 'SELECT id, account, outcome, device, attempts FROM admin_sign_in', array_map(static fn (array $row): string => str_replace('sign-in:', '', Row::string($row, 'id')), $rows)));
        $groups = self::groups($pdo, $rows);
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

        return array_map(static function (array $row) use ($groups, $signIns, $events, $activities, $requests, $customers, $services, $appointments, $name, $iso): array {
            $event = $events[Row::nullableString($row, 'auditId') ?? ''] ?? null;
            $signIn = $signIns[str_replace('sign-in:', '', Row::string($row, 'id'))] ?? null;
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
                    'actorId' => Row::string($event, 'actorType') === 'ADMIN' ? Row::string($event, 'actorId') : null,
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
                'signIn' => $signIn === null ? null : [
                    'account' => Row::string($signIn, 'account'),
                    'outcome' => Row::string($signIn, 'outcome'),
                    'device' => Row::nullableString($signIn, 'device'),
                    'attempts' => Row::int($signIn, 'attempts'),
                ],
                'group' => $groups[Row::nullableString($row, 'auditId') ?? ''] ?? [],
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
     * Les visites déplacées ou annulées d'un geste : tous leurs soins, par
     * heure, sous la ligne du premier.
     *
     * @param non-empty-list<array<string, mixed>> $rows
     * @return array<string, list<array{serviceName: string, categoryName: ?string, startsAt: string, previousStartsAt: ?string}>>
     */
    private static function groups(PDO $pdo, array $rows): array
    {
        $ids = array_values(array_filter(array_map(static fn (array $row): ?string => Row::nullableString($row, 'auditId'), $rows)));
        if ($ids === []) {
            return [];
        }
        $marks = implode(', ', array_fill(0, count($ids), '?'));
        $first = "COALESCE(JSON_VALUE(e.changes, '$.after.groupedWith'), e.id)";
        // Une visite s'écrit d'un trait : borner la date garde la recherche sur l'index.
        $members = Sql::rows(
            $pdo,
            "SELECT {$first} AS firstId, e.entityLabel, c.name AS categoryName,
                    JSON_VALUE(e.changes, '$.before.startsAt') AS previousStartsAt, JSON_VALUE(e.changes, '$.after.startsAt') AS startsAt
               FROM audit_event e
               LEFT JOIN appointment a ON a.id = e.entityId
               LEFT JOIN service s ON s.id = a.serviceId
               LEFT JOIN service_category c ON c.id = s.categoryId
              WHERE e.entityType = 'APPOINTMENT' AND e.action IN ('RESCHEDULED', 'CANCELLED') AND {$first} IN ({$marks})
                AND e.createdAt BETWEEN ? AND CAST(? AS DATETIME(3)) + INTERVAL 1 MINUTE
              ORDER BY startsAt, e.id",
            [...$ids, Row::string($rows[count($rows) - 1], 'createdAt'), Row::string($rows[0], 'createdAt')],
        );
        $groups = [];
        foreach ($members as $member) {
            $startsAt = Row::nullableString($member, 'startsAt') ?? '';
            $previous = Row::nullableString($member, 'previousStartsAt');
            $groups[Row::string($member, 'firstId')][] = [
                'serviceName' => Row::nullableString($member, 'entityLabel') ?? '',
                'categoryName' => Row::nullableString($member, 'categoryName'),
                'startsAt' => $startsAt,
                'previousStartsAt' => $previous === $startsAt ? null : $previous,
            ];
        }

        return array_filter($groups, static fn (array $group): bool => count($group) > 1);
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
