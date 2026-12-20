<?php

declare(strict_types=1);

namespace Arbeaute\Catalog;

use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use PDO;
use Throwable;

/**
 * La publication automatique du site. Les pages publiques sont prérendues
 * depuis le catalogue : une modification qui s'y voit (soin, groupe, forfait,
 * horaires habituels, règles affichées) pose une demande, et `cron.php publish`
 * lance le workflow de déploiement de GitHub.
 *
 * Toutes les heures viennent de MariaDB (`UTC_TIMESTAMP(3)`) : la demande,
 * l'envoi et l'instant de lecture du catalogue se comparent sur une seule
 * horloge.
 */
final class Publication
{
    /** Délai de regroupement : une série de retouches part en un seul build. */
    public const int QUIET_SECONDS = 120;
    /** Au-delà, un build lancé et jamais arrivé est signalé comme échoué. */
    public const int STALE_MINUTES = 30;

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
     * L'état affiché dans l'administration :
     * - `up-to-date` : le site en ligne contient la dernière modification ;
     * - `pending` : un build est attendu ou en cours ;
     * - `stalled` : lancé il y a plus de 30 minutes sans arriver.
     *
     * @return array{state: string}
     */
    public static function status(PDO $pdo): array
    {
        $row = Sql::rows(
            $pdo,
            "SELECT requestedAt IS NOT NULL AND (publishedAt IS NULL OR publishedAt < requestedAt) AS pending,
                    dispatchedAt IS NOT NULL AND dispatchedAt >= requestedAt AND dispatchedAt < UTC_TIMESTAMP(3) - INTERVAL ? MINUTE AS stalled
             FROM site_publication WHERE id = 'default'",
            [self::STALE_MINUTES],
        )[0] ?? null;
        if ($row === null || !Row::bool($row, 'pending')) {
            return ['state' => 'up-to-date'];
        }

        return ['state' => Row::bool($row, 'stalled') ? 'stalled' : 'pending'];
    }

    /**
     * Lance le build si une demande est plus récente que le dernier envoi et
     * que plus rien n'a bougé depuis `QUIET_SECONDS`. Renvoie ce qui s'est passé,
     * pour le journal du cron.
     */
    public static function dispatchIfDue(PDO $pdo, ?WorkflowDispatcher $dispatcher): string
    {
        $due = Sql::rows(
            $pdo,
            "SELECT 1 FROM site_publication WHERE id = 'default' AND requestedAt IS NOT NULL
               AND (publishedAt IS NULL OR publishedAt < requestedAt)
               AND (dispatchedAt IS NULL OR dispatchedAt < requestedAt)
               AND requestedAt <= UTC_TIMESTAMP(3) - INTERVAL ? SECOND",
            [self::QUIET_SECONDS],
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
