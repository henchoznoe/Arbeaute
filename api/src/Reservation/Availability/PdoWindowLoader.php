<?php

declare(strict_types=1);

namespace Arbeaute\Reservation\Availability;

use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use Arbeaute\Reservation\LocalTime;
use PDO;

/**
 * Le seul accès à la base du moteur de créneaux : quatre requêtes, quelle que
 * soit la longueur de la plage.
 */
final readonly class PdoWindowLoader implements WindowLoader
{
    /**
     * Un rendez-vous voisin peut déborder sur la plage par sa préparation ou
     * son nettoyage : la fenêtre interrogée est élargie d'un jour de chaque côté.
     */
    private const string APPOINTMENT_MARGIN = '1 day';

    public function __construct(private PDO $pdo)
    {
    }

    public function load(WindowRequest $request): ?AvailabilityWindow
    {
        $timings = $request->timings;
        $validUntil = $request->validUntil;

        if ($timings === null) {
            $row = $this->bookableService($request);
            if ($row === null) {
                return null;
            }
            $timings = new ServiceTimings(Row::int($row, 'durationMinutes'), Row::int($row, 'preparationMinutes'), Row::int($row, 'cleanupMinutes'));
            $validUntil = $request->withRealdeals ? Row::nullableString($row, 'realdealsValidUntil') : null;
        }

        $rangeStart = LocalTime::localDayBounds($request->fromDateKey)['start'];
        $rangeEnd = LocalTime::localDayBounds($request->toDateKey)['end'];

        $weekly = array_map(
            static fn (array $row): WeeklyRange => new WeeklyRange(Row::int($row, 'dayOfWeek'), Row::int($row, 'startMinute'), Row::int($row, 'endMinute')),
            Sql::rows($this->pdo, 'SELECT dayOfWeek, startMinute, endMinute FROM weekly_availability'),
        );

        $exceptions = array_map(
            static fn (array $row): ExceptionPeriod => new ExceptionPeriod(
                Row::string($row, 'type') === 'AVAILABLE',
                LocalTime::fromDatabase(Row::string($row, 'startsAt')),
                LocalTime::fromDatabase(Row::string($row, 'endsAt')),
            ),
            Sql::rows(
                $this->pdo,
                'SELECT type, startsAt, endsAt FROM availability_exception WHERE startsAt < ? AND endsAt > ?',
                [LocalTime::toDatabase($rangeEnd), LocalTime::toDatabase($rangeStart)],
            ),
        );

        $excluded = $request->excludeAppointmentIds;
        $exclusion = $excluded === [] ? '' : ' AND id NOT IN (' . implode(', ', array_fill(0, count($excluded), '?')) . ')';

        $appointments = array_map(
            static fn (array $row): BookedAppointment => new BookedAppointment(
                LocalTime::fromDatabase(Row::string($row, 'startsAt')),
                LocalTime::fromDatabase(Row::string($row, 'endsAt')),
                Row::int($row, 'preparationMinutes'),
                Row::int($row, 'cleanupMinutes'),
            ),
            Sql::rows(
                $this->pdo,
                "SELECT startsAt, endsAt, preparationMinutes, cleanupMinutes
                   FROM appointment
                  WHERE status = 'CONFIRMED' AND startsAt < ? AND endsAt > ?{$exclusion}",
                [
                    LocalTime::toDatabase($rangeEnd->modify('+' . self::APPOINTMENT_MARGIN)),
                    LocalTime::toDatabase($rangeStart->modify('-' . self::APPOINTMENT_MARGIN)),
                    ...$excluded,
                ],
            ),
        );

        return new AvailabilityWindow($timings, $validUntil, $weekly, $exceptions, [...$appointments, ...$request->busy]);
    }

    /**
     * Un bon Realdeals ouvre un soin même masqué du catalogue, tant que le bon
     * court encore et que sa catégorie est active. Sinon, le soin doit être
     * visible.
     *
     * @return array<string, mixed>|null
     */
    private function bookableService(WindowRequest $request): ?array
    {
        $sql = $request->withRealdeals
            ? 'SELECT s.durationMinutes, s.preparationMinutes, s.cleanupMinutes, s.realdealsValidUntil
                 FROM service s JOIN service_category c ON c.id = s.categoryId
                WHERE s.id = ? AND s.isBookable = 1 AND s.isArchived = 0 AND s.realdealsValidUntil >= ? AND c.isActive = 1'
            : 'SELECT durationMinutes, preparationMinutes, cleanupMinutes, realdealsValidUntil
                 FROM service WHERE id = ? AND isBookable = 1 AND isArchived = 0 AND isVisible = 1';
        $parameters = $request->withRealdeals ? [$request->serviceId, $request->fromDateKey] : [$request->serviceId];

        return Sql::rows($this->pdo, $sql . ' LIMIT 1', $parameters)[0] ?? null;
    }
}
