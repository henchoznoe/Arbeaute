<?php

declare(strict_types=1);

namespace Arbeaute\Packages;

use Arbeaute\Reservation\LocalTime;
use DateTimeImmutable;

/** Port de `lib/packages/domain.ts`. */
final class PackageRules
{
    /** @var list<int> */
    public const array INSTALLMENT_COUNTS = [1, 2, 3];

    public static function isInstallmentCount(int $value): bool
    {
        return in_array($value, self::INSTALLMENT_COUNTS, true);
    }

    /** La validité court depuis la première séance ; une prolongation l'emporte. */
    public static function expiry(?DateTimeImmutable $validityStartsAt, int $validityMonths, ?DateTimeImmutable $expiresAtOverride): ?DateTimeImmutable
    {
        return $expiresAtOverride ?? ($validityStartsAt === null ? null : LocalTime::addMonths($validityStartsAt, $validityMonths));
    }

    /**
     * @param list<string> $creditStates
     * @return array{used: int, remaining: int, decisions: int}
     */
    public static function creditSummary(int $sessionCount, array $creditStates): array
    {
        $used = count(array_filter($creditStates, static fn (string $state): bool => $state !== 'RETURNED'));
        $decisions = count(array_filter($creditStates, static fn (string $state): bool => $state === 'DECISION_REQUIRED'));

        return ['used' => $used, 'remaining' => max(0, $sessionCount - $used), 'decisions' => $decisions];
    }

    /** Le prix du forfait n'est compté qu'une fois, sur son rendez-vous de recette. */
    public static function appointmentRevenueCents(int $servicePriceCents, bool $hasRealdeals = false, ?int $recognisedPackagePriceCents = null, bool $isPackageSession = false): int
    {
        if ($recognisedPackagePriceCents !== null) {
            return $recognisedPackagePriceCents;
        }

        return $isPackageSession || $hasRealdeals ? 0 : $servicePriceCents;
    }

    public static function formatInstallmentChoice(int $count): string
    {
        return $count === 1 ? 'Paiement en une fois' : "Paiement en {$count} fois";
    }
}
