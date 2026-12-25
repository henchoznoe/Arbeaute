<?php

declare(strict_types=1);

namespace Arbeaute\Catalog;

use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use Arbeaute\Reservation\LocalTime;
use PDO;

/**
 * Les adresses publiques du moment. Les pages sont prérendues la nuit : une
 * prestation ajoutée dans la journée a déjà son adresse ici, et sa place dans
 * le plan du site.
 */
final class PublicPages
{
    /**
     * Les pages légales restent indexables mais hors du plan : leur place dans
     * le budget d'exploration revient aux pages qui font venir du monde.
     */
    private const array FIXED = ['', '/reservation', '/prestations', '/forfaits', '/institut', '/contact'];

    public static function sitemap(PDO $pdo, string $origin): string
    {
        $urls = array_map(static fn (string $path): string => self::url($origin . $path), self::FIXED);
        foreach (self::treatments($pdo) as $slug => $lastModified) {
            $urls[] = self::url("{$origin}/prestations/{$slug}", $lastModified);
        }

        return "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n" . implode("\n", $urls) . "\n</urlset>\n";
    }

    /**
     * Les pages `/prestations/…`, familles d'abord, avec leur vraie date
     * d'édition : Google demande que `lastmod` corresponde à un changement réel.
     * Une famille change quand l'un de ses soins change ; celle d'un seul soin
     * n'a pas de page (même règle que `hasFamilyPage`, `family.ts`).
     *
     * @return array<string, string> adresse courte => date ISO
     */
    public static function treatments(PDO $pdo): array
    {
        $families = [];
        $services = [];
        foreach (Sql::rows(
            $pdo,
            'SELECT s.slug, c.slug AS family, GREATEST(s.updatedAt, c.updatedAt) AS lastModified
               FROM service s JOIN service_category c ON c.id = s.categoryId
              WHERE s.isVisible = 1 AND s.isArchived = 0 AND c.isActive = 1 ORDER BY c.sortOrder, c.name, s.slug',
        ) as $row) {
            $date = LocalTime::toIso(LocalTime::fromDatabase(Row::string($row, 'lastModified')));
            $services[Row::string($row, 'slug')] = $date;
            $families[Row::string($row, 'family')][Row::string($row, 'slug')] = $date;
        }
        $pages = [];
        foreach ($families as $family => $members) {
            if (count($members) > 1 && !isset($members[$family])) {
                $pages[$family] = max($members);
            }
        }

        return $pages + $services;
    }

    private static function url(string $location, ?string $lastModified = null): string
    {
        return '  <url><loc>' . htmlspecialchars($location, ENT_XML1) . '</loc>' . ($lastModified === null ? '' : "<lastmod>{$lastModified}</lastmod>") . '</url>';
    }
}
