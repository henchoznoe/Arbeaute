<?php

declare(strict_types=1);

namespace Arbeaute\Catalog;

use Arbeaute\Database\Sql;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

/**
 * La reconstruction des pages prérendues, celles que Google lit. Les visiteurs
 * ne l'attendent pas : leur navigateur relit le catalogue en direct. Une
 * modification qui se voit sur ces pages (soin, groupe, forfait, horaires
 * habituels, règles affichées) pose une demande, et `cron.php publish` lance la
 * nuit suivante le workflow de déploiement de GitHub.
 *
 * Toutes les heures viennent de MariaDB (`UTC_TIMESTAMP(3)`) : la demande,
 * l'envoi et l'instant de lecture du catalogue se comparent sur une seule
 * horloge.
 */
final class Publication
{
    /** Délai de regroupement : une série de retouches part en un seul build. */
    public const int QUIET_SECONDS = 120;
    /** Heures suisses où un build peut partir : de 2 h à 6 h. */
    private const array NIGHT_HOURS = [2, 3, 4, 5];
    /** Un build lancé et jamais arrivé repart la nuit d'après, pas la même. */
    private const int RETRY_HOURS = 12;

    /** À appeler dans la transaction de la modification, pour qu'elles valent ensemble. */
    public static function request(PDO $pdo): void
    {
        Sql::run($pdo, "INSERT INTO site_publication (id, requestedAt) VALUES ('default', UTC_TIMESTAMP(3)) ON DUPLICATE KEY UPDATE requestedAt = VALUES(requestedAt)");
    }

    /** L'heure de la base, que le build garde comme instant de lecture du catalogue. */
    public static function now(PDO $pdo): string
    {
        $value = Sql::scalar($pdo, 'SELECT UTC_TIMESTAMP(3)');

        return is_string($value) ? $value : '';
    }

    /**
     * La nuit, lance le build si une demande n'est pas encore en ligne et que
     * plus rien n'a bougé depuis `QUIET_SECONDS`. Renvoie ce qui s'est passé,
     * pour le journal du cron.
     *
     * @phpstan-impure
     */
    public static function dispatchIfDue(PDO $pdo, ?WorkflowDispatcher $dispatcher, DateTimeImmutable $now): string
    {
        if (!in_array((int) $now->setTimezone(new DateTimeZone('Europe/Zurich'))->format('G'), self::NIGHT_HOURS, true)) {
            return 'Rien avant cette nuit.';
        }
        $due = Sql::rows(
            $pdo,
            "SELECT 1 FROM site_publication WHERE id = 'default' AND requestedAt IS NOT NULL
               AND (publishedAt IS NULL OR publishedAt < requestedAt)
               AND (dispatchedAt IS NULL OR dispatchedAt < requestedAt OR dispatchedAt < UTC_TIMESTAMP(3) - INTERVAL ? HOUR)
               AND requestedAt <= UTC_TIMESTAMP(3) - INTERVAL ? SECOND",
            [self::RETRY_HOURS, self::QUIET_SECONDS],
        );
        if ($due === []) {
            return 'Rien à publier.';
        }
        if ($dispatcher === null) {
            return 'Publication demandée, mais GITHUB_DISPATCH_TOKEN est absent : rien n’est lancé.';
        }

        // L'heure est relevée avant l'appel : une modification faite pendant
        // l'envoi reste plus récente, donc due au passage suivant.
        $at = self::now($pdo);
        try {
            $dispatcher->dispatch();
        } catch (Throwable $exception) {
            Sql::run($pdo, "UPDATE site_publication SET lastError = ? WHERE id = 'default'", [mb_substr($exception->getMessage(), 0, 500)]);

            return 'Échec du lancement : ' . $exception->getMessage();
        }
        Sql::run($pdo, "UPDATE site_publication SET dispatchedAt = ?, lastError = NULL WHERE id = 'default'", [$at]);

        return 'Mise en ligne lancée.';
    }

    /**
     * Appelé par `remote-release.sh` une fois le site publié, avec l'instant
     * où le build a lu le catalogue : ce qui a changé depuis reste à publier.
     */
    public static function markPublished(PDO $pdo, string $catalogReadAt): void
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}(\.\d{1,6})?$/', $catalogReadAt) !== 1) {
            throw new \InvalidArgumentException('Instant de lecture du catalogue illisible.');
        }
        Sql::run($pdo, "UPDATE site_publication SET publishedAt = GREATEST(COALESCE(publishedAt, ?), ?) WHERE id = 'default'", [$catalogReadAt, $catalogReadAt]);
    }
}
