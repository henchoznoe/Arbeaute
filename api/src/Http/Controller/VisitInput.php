<?php

declare(strict_types=1);

namespace Arbeaute\Http\Controller;

use Arbeaute\Http\Input;
use Arbeaute\Http\InvalidInput;
use Arbeaute\Reservation\Visit;
use DateTimeImmutable;

/** Lecture et limites des visites reçues. */
final class VisitInput
{
    /**
     * La nouvelle forme de `POST /api/bookings`.
     *
     * @return non-empty-list<array{startsAt: DateTimeImmutable, services: non-empty-list<array{serviceId: string, hasRealdeals: bool}>}> 1 à 4
     */
    public static function visits(mixed $visits): array
    {
        if (!is_array($visits) || !array_is_list($visits) || $visits === [] || count($visits) > Visit::MAX_VISITS) {
            throw new InvalidInput('visits');
        }

        return array_map(static function (mixed $visit): array {
            if (!is_array($visit) || !is_array($visit['services'] ?? null)) {
                throw new InvalidInput('visits');
            }
            $startsAt = Input::parseInstant($visit['startsAt'] ?? null, 'visits');
            // Hors de ces années, le calcul des jours échoue au lieu de refuser.
            if ($startsAt->format('Y') < '2000' || $startsAt->format('Y') > '2999') {
                throw new InvalidInput('visits');
            }

            return ['startsAt' => $startsAt, 'services' => self::choices($visit['services'])];
        }, $visits);
    }

    /**
     * @param array<mixed> $services
     * @return non-empty-list<array{serviceId: string, hasRealdeals: bool}> 1 à 3, sans doublon
     */
    public static function choices(array $services): array
    {
        if (!array_is_list($services) || count($services) > Visit::MAX_SERVICES) {
            throw new InvalidInput('visits');
        }
        $choices = [];
        foreach ($services as $service) {
            $id = is_array($service) ? $service['serviceId'] ?? null : null;
            $hasRealdeals = is_array($service) ? $service['hasRealdeals'] ?? false : null;
            // MariaDB ignore les espaces de fin : sans rognage, `svc ` doublerait `svc`.
            $id = is_string($id) ? trim($id) : null;
            if ($id === null || $id === '' || strlen($id) > 191 || !is_bool($hasRealdeals)) {
                throw new InvalidInput('visits');
            }
            $choices[$id] = ['serviceId' => $id, 'hasRealdeals' => $hasRealdeals];
        }
        if ($choices === [] || count($choices) !== count($services)) {
            throw new InvalidInput('visits');
        }

        return array_values($choices);
    }

    /**
     * `instant~id1.id2,…` : les dates déjà choisies, au plus une de moins que
     * le maximum d'une réservation.
     *
     * @return list<array{startsAt: DateTimeImmutable, serviceIds: non-empty-list<string>}>
     */
    public static function busy(string $busy): array
    {
        if ($busy === '') {
            return [];
        }
        $entries = explode(',', $busy);
        if (count($entries) >= Visit::MAX_VISITS) {
            throw new InvalidInput('visits');
        }

        return array_map(static function (string $entry): array {
            $parts = explode('~', $entry);
            if (count($parts) !== 2) {
                throw new InvalidInput('visits');
            }
            $choices = self::choices(array_map(static fn (string $id): array => ['serviceId' => $id], explode('.', $parts[1])));

            return ['startsAt' => Input::parseInstant($parts[0], 'visits'), 'serviceIds' => array_column($choices, 'serviceId')];
        }, $entries);
    }
}
