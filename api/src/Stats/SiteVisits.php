<?php

declare(strict_types=1);

namespace Arbeaute\Stats;

use Arbeaute\Admin\AdminReport;
use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use Arbeaute\Reservation\LocalTime;
use DateTimeImmutable;
use PDO;

/**
 * Combien de visites, d'où elles viennent, lesquelles réservent. Seuls des
 * totaux par jour sont gardés : ni adresse IP, ni appareil, ni parcours, et
 * aucun cookie. On ne peut donc pas compter des personnes, seulement des visites.
 */
final class SiteVisits
{
    private const array PAGES = [
        '/', '/prestations', '/forfaits', '/institut', '/contact', '/reservation', '/mes-rendez-vous',
        '/mentions-legales', '/conditions-generales', '/politique-de-confidentialite',
    ];

    /** Fin du nom de domaine → origine ; tout le reste est « autre ». */
    private const array SOURCES = [
        'google' => ['google.com', 'google.ch', 'google.fr', 'google.de', 'google.it', 'com.google.android.googlequicksearchbox'],
        'instagram' => ['instagram.com'],
        'facebook' => ['facebook.com', 'fb.com', 'fb.me'],
        'whatsapp' => ['whatsapp.com', 'wa.me'],
        'tiktok' => ['tiktok.com'],
        'recherche' => ['bing.com', 'duckduckgo.com', 'ecosia.org', 'qwant.com', 'yahoo.com', 'search.brave.com', 'startpage.com'],
        'ia' => ['chatgpt.com', 'openai.com', 'perplexity.ai', 'claude.ai', 'copilot.microsoft.com', 'gemini.google.com'],
        'annuaire' => ['local.ch', 'search.ch', '1820.ch'],
        'realdeals' => ['realdeals.ch'],
    ];

    /** `?utm_source=` d'un lien qu'on pose soi-même, comme celui de la fiche Google. */
    private const array CAMPAIGNS = ['fiche-google', 'instagram', 'facebook', 'whatsapp', 'tiktok', 'email'];

    /** L'origine d'une arrivée, toujours prise dans une liste fermée. */
    public static function source(?string $referrerHost, ?string $campaign): string
    {
        if ($campaign !== null && in_array(strtolower($campaign), self::CAMPAIGNS, true)) {
            return strtolower($campaign);
        }
        $host = strtolower(trim((string) $referrerHost));
        if ($host === '') {
            return 'direct';
        }
        $found = 'autre';
        $length = 0;
        foreach (self::SOURCES as $source => $domains) {
            foreach ($domains as $domain) {
                // Le domaine le plus précis l'emporte : gemini.google.com n'est pas une recherche.
                if (($host === $domain || str_ends_with($host, ".{$domain}")) && strlen($domain) > $length) {
                    $found = $source;
                    $length = strlen($domain);
                }
            }
        }

        return $found;
    }

    /** Une page du site, ou `null` : une adresse inventée ne remplit pas la table. */
    public static function page(PDO $pdo, string $path): ?string
    {
        $path = $path === '/' ? $path : rtrim($path, '/');
        if (in_array($path, self::PAGES, true)) {
            return $path;
        }
        if (preg_match('#^/prestations/([a-z0-9-]{1,150})$#', $path, $match) !== 1) {
            return null;
        }

        return Sql::int($pdo, 'SELECT (SELECT COUNT(*) FROM service WHERE slug = ?) + (SELECT COUNT(*) FROM service_category WHERE slug = ?)', [$match[1], $match[1]]) > 0 ? $path : null;
    }

    /** @param 'PAGE'|'ARRIVAL'|'BOOKING' $kind */
    public static function add(PDO $pdo, string $kind, string $label, DateTimeImmutable $now): void
    {
        Sql::run($pdo, 'INSERT INTO site_visit (day, kind, label) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE total = total + 1', [LocalTime::localDateKey($now), $kind, $label]);
    }

    /**
     * Un mois ou une année, du plus fréquent au plus rare.
     *
     * @return array{period: string, thisMonth: string, firstDay: ?string, sources: list<array{source: string, arrivals: int, bookings: int}>, pages: list<array{path: string, total: int}>}
     */
    public static function report(PDO $pdo, string $period, DateTimeImmutable $now): array
    {
        ['from' => $from, 'to' => $to] = AdminReport::bounds($period);
        $sources = [];
        $pages = [];
        foreach (Sql::rows($pdo, 'SELECT kind, label, SUM(total) AS total FROM site_visit WHERE day >= ? AND day < ? GROUP BY kind, label ORDER BY total DESC, label', [$from, $to]) as $row) {
            $label = Row::string($row, 'label');
            $total = (int) Row::string($row, 'total');
            if (Row::string($row, 'kind') === 'PAGE') {
                $pages[] = ['path' => $label, 'total' => $total];
                continue;
            }
            $known = $sources[$label] ?? ['source' => $label, 'arrivals' => 0, 'bookings' => 0];
            $known[Row::string($row, 'kind') === 'ARRIVAL' ? 'arrivals' : 'bookings'] = $total;
            $sources[$label] = $known;
        }
        usort($sources, static fn (array $a, array $b): int => [$b['arrivals'], $b['bookings'], $a['source']] <=> [$a['arrivals'], $a['bookings'], $b['source']]);
        $first = Sql::rows($pdo, 'SELECT MIN(day) AS firstDay FROM site_visit')[0] ?? ['firstDay' => null];

        return [
            'period' => $period,
            'thisMonth' => substr(LocalTime::localDateKey($now), 0, 7),
            'firstDay' => Row::nullableString($first, 'firstDay'),
            'sources' => $sources,
            'pages' => $pages,
        ];
    }
}
