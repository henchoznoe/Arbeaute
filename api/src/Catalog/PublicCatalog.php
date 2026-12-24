<?php

declare(strict_types=1);

namespace Arbeaute\Catalog;

use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use Arbeaute\Reservation\LocalTime;
use PDO;

/**
 * Port de `lib/catalog/queries.ts` et `lib/packages/queries.ts`. C'est ce que
 * lit le build pour prérendre les pages publiques, et ce que les pages relisent
 * au chargement pour afficher les prix du moment.
 */
final class PublicCatalog
{
    private const string SERVICE_FIELDS = 's.id, s.slug, s.name, s.description,
        s.durationMinutes, s.priceCents, s.priceNote, s.imageUrl, s.imageDisplayMode, s.consentFormUrl, s.isBookable';

    /**
     * Prestations visibles, groupées par catégorie active — accueil et pages soins.
     *
     * @return list<array<string, mixed>>
     */
    public static function categories(PDO $pdo): array
    {
        $categories = Sql::rows($pdo, 'SELECT id, slug, name, description, color FROM service_category WHERE isActive = 1 ORDER BY sortOrder, name');
        $services = Sql::rows($pdo, 'SELECT s.categoryId, ' . self::SERVICE_FIELDS . ' FROM service s WHERE s.isVisible = 1 AND s.isArchived = 0 ORDER BY s.sortOrder, s.name');

        return array_map(static fn (array $category): array => [
            'id' => Row::string($category, 'id'),
            'slug' => Row::string($category, 'slug'),
            'name' => Row::string($category, 'name'),
            'description' => Row::nullableString($category, 'description'),
            'color' => Row::string($category, 'color'),
            'services' => array_values(array_map(
                self::service(...),
                array_filter($services, static fn (array $service): bool => Row::nullableString($service, 'categoryId') === Row::string($category, 'id')),
            )),
        ], $categories);
    }

    /**
     * Prestations réservables en ligne, à plat — tunnel de réservation. Un soin
     * masqué reste réservable avec un bon Realdeals encore valable.
     *
     * @return list<array<string, mixed>>
     */
    public static function bookableServices(PDO $pdo): array
    {
        return array_map(static fn (array $row): array => [
            ...self::service($row),
            'realdealsValidUntil' => Row::nullableString($row, 'realdealsValidUntil'),
            'realdealsOnly' => !Row::bool($row, 'isVisible'),
            'categoryName' => Row::string($row, 'categoryName'),
        ], Sql::rows(
            $pdo,
            'SELECT ' . self::SERVICE_FIELDS . ', s.isVisible, s.realdealsValidUntil, c.name AS categoryName
               FROM service s JOIN service_category c ON c.id = s.categoryId
              WHERE c.isActive = 1 AND s.isBookable = 1 AND s.isArchived = 0 AND (s.isVisible = 1 OR s.realdealsValidUntil IS NOT NULL)
              ORDER BY c.sortOrder, c.name, s.sortOrder, s.name',
        ));
    }

    /**
     * Forfaits proposés, avec leurs soins encore réservables.
     *
     * @return list<array<string, mixed>>
     */
    public static function packages(PDO $pdo): array
    {
        $packages = Sql::rows($pdo, 'SELECT id, slug, name, description, priceCents, sessionCount, validityMonths, imageUrl FROM package WHERE isVisible = 1 AND isArchived = 0 ORDER BY sortOrder, name');
        $result = [];
        foreach ($packages as $package) {
            $services = array_map(static fn (array $row): array => [
                'id' => Row::string($row, 'id'),
                'slug' => Row::string($row, 'slug'),
                'name' => Row::string($row, 'name'),
                'durationMinutes' => Row::int($row, 'durationMinutes'),
                'priceCents' => Row::int($row, 'priceCents'),
                'categoryName' => Row::string($row, 'categoryName'),
            ], Sql::rows(
                $pdo,
                'SELECT s.id, s.slug, s.name, s.durationMinutes, s.priceCents, c.name AS categoryName
                   FROM package_service ps JOIN service s ON s.id = ps.serviceId JOIN service_category c ON c.id = s.categoryId
                  WHERE ps.packageId = ? AND s.isArchived = 0 AND s.isBookable = 1 AND s.isVisible = 1 AND c.isActive = 1
                  ORDER BY ps.sortOrder',
                [Row::string($package, 'id')],
            ));
            if ($services === []) {
                continue;
            }
            $result[] = [
                'id' => Row::string($package, 'id'),
                'slug' => Row::string($package, 'slug'),
                'name' => Row::string($package, 'name'),
                'description' => Row::nullableString($package, 'description'),
                'priceCents' => Row::int($package, 'priceCents'),
                'sessionCount' => Row::int($package, 'sessionCount'),
                'validityMonths' => Row::int($package, 'validityMonths'),
                'imageUrl' => Row::nullableString($package, 'imageUrl'),
                'services' => $services,
            ];
        }

        return $result;
    }

    /**
     * Les pages soins du sitemap, avec leur vraie date d'édition : Google
     * demande que `lastmod` corresponde à un changement réel.
     *
     * @return list<array{slug: string, lastModified: string}>
     */
    public static function sitemapEntries(PDO $pdo): array
    {
        return array_map(static fn (array $row): array => [
            'slug' => Row::string($row, 'slug'),
            'lastModified' => LocalTime::toIso(LocalTime::fromDatabase(Row::string($row, 'lastModified'))),
        ], Sql::rows(
            $pdo,
            'SELECT s.slug, GREATEST(s.updatedAt, c.updatedAt) AS lastModified
               FROM service s JOIN service_category c ON c.id = s.categoryId
              WHERE s.isVisible = 1 AND s.isArchived = 0 AND c.isActive = 1 ORDER BY s.slug',
        ));
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function service(array $row): array
    {
        return [
            'id' => Row::string($row, 'id'),
            'slug' => Row::string($row, 'slug'),
            'name' => Row::string($row, 'name'),
            'description' => Row::nullableString($row, 'description'),
            'durationMinutes' => Row::int($row, 'durationMinutes'),
            'priceCents' => Row::int($row, 'priceCents'),
            'priceNote' => Row::nullableString($row, 'priceNote'),
            'imageUrl' => Row::nullableString($row, 'imageUrl'),
            'imageDisplayMode' => Row::string($row, 'imageDisplayMode'),
            'consentFormUrl' => Row::nullableString($row, 'consentFormUrl'),
            'isBookable' => Row::bool($row, 'isBookable'),
        ];
    }
}
