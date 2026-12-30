<?php

declare(strict_types=1);

/*
 * Tâches planifiées, lancées en ligne de commande par les crons de hPanel
 * (jamais par HTTP) :
 *
 *   php api/bin/cron.php publish     une fois par nuit : relance la construction
 *                                    des pages si le catalogue a changé
 *   php api/bin/cron.php published   appelé par remote-release.sh après une
 *                                    publication : note l'instant de lecture
 *                                    du catalogue que le site contient
 *
 *   php api/bin/cron.php outbox      toutes les 5 minutes : clôt les demandes
 *                                    restées sans réponse, puis envoie les e-mails
 *                                    en attente, au débit permis par Hostinger
 *   php api/bin/cron.php reminders   chaque matin : rappels, deux jours ouvrables avant puis la veille ; avis, le lendemain de la première visite
 *   php api/bin/cron.php weekly-digest  le dimanche soir : bilan d'Arzu
 *   php api/bin/cron.php backup      chaque nuit : efface les connexions de plus de 90 jours, puis copie la base
 */

use Arbeaute\Admin\AdminSignIns;
use Arbeaute\Catalog\GithubDispatcher;
use Arbeaute\Catalog\Publication;
use Arbeaute\Config;
use Arbeaute\Database\Backup;
use Arbeaute\Database\Database;
use Arbeaute\Database\DatabaseConfig;
use Arbeaute\Mail\Outbox;
use Arbeaute\Mail\ScheduledMail;
use Arbeaute\Mail\SmtpMailer;
use Arbeaute\Notifications\MailNotifier;
use Arbeaute\Reservation\LateRequests;
use Arbeaute\Support\SystemClock;
use Dotenv\Dotenv;

require dirname(__DIR__) . '/vendor/autoload.php';

if (PHP_SAPI !== 'cli') {
    exit(1);
}

Dotenv::createImmutable(dirname(__DIR__))->safeLoad();
$task = $argv[1] ?? '';

try {
    $pdo = Database::connect(DatabaseConfig::fromEnvironment());
    $config = Config::fromEnvironment();
    $now = (new SystemClock())->now();
    $drain = static function () use ($pdo, $config, $now): string {
        if (!$config->emailsEnabled()) {
            return 'Envoi désactivé (MAIL_HOST absent).';
        }
        $report = Outbox::drain($pdo, new SmtpMailer($config), $config, $now);

        return "E-mails : {$report['sent']} envoyés, {$report['failed']} en échec, {$report['deferred']} reportés.";
    };
    switch ($task) {
        case 'outbox':
            // Une clôture en échec ne retient pas les autres e-mails.
            try {
                $notifier = new MailNotifier(static fn (): PDO => $pdo, $config, new SystemClock());
                echo 'Demandes sans réponse : ' . (new LateRequests($pdo))->expireDue($now, $notifier) . ".\n";
            } finally {
                echo $drain(), "\n";
            }
            break;
        case 'reminders':
            $report = ScheduledMail::queueReminders($pdo, $config, $now);
            echo "Rappels : {$report['queued']} préparés, {$report['skipped']} déjà faits, {$report['withoutEmail']} sans adresse.\n";
            echo 'Avis demandés : ' . ScheduledMail::queueReviewRequests($pdo, $config, $now) . ".\n", $drain(), "\n";
            break;
        case 'weekly-digest':
            $report = ScheduledMail::queueWeeklyDigest($pdo, $config, $now);
            echo "Bilan {$report['periodLabel']} : {$report['visitCount']} visites, " . ($report['queued'] ? 'préparé' : 'non envoyé') . ".\n", $drain(), "\n";
            break;
        case 'backup':
            AdminSignIns::purge($pdo, $now);
            $file = (new Backup($pdo, $config->backupPath()))->run($now);
            echo "Sauvegarde : {$file}\n";
            break;
        case 'publish':
            $dispatcher = $config->githubDispatchToken === '' ? null : new GithubDispatcher($config->githubDispatchToken, $config->githubRepository);
            echo Publication::dispatchIfDue($pdo, $dispatcher, $now), "\n";
            break;
        case 'published':
            // Écrit par scripts/package.ts quand le build a lu le catalogue en ligne.
            $file = dirname(__DIR__) . '/catalog-version.txt';
            if (!is_file($file)) {
                echo "Catalogue de l’instantané : rien à noter.\n";
                break;
            }
            Publication::markPublished($pdo, trim((string) file_get_contents($file)));
            echo "Publication notée.\n";
            break;
        default:
            fwrite(STDERR, "Tâche inconnue. Tâches : outbox, reminders, weekly-digest, backup, publish, published.\n");
            exit(2);
    }
} catch (Throwable $exception) {
    fwrite(STDERR, "Échec de {$task} : " . $exception->getMessage() . "\n");
    exit(1);
}
