<?php

declare(strict_types=1);

use Arbeaute\Config;
use Arbeaute\Database\Database;
use Arbeaute\Database\DatabaseConfig;
use Arbeaute\Http\ApplicationFactory;
use Arbeaute\Http\Services;
use Arbeaute\Mail\Outbox;
use Arbeaute\Mail\SmtpMailer;
use Arbeaute\Notifications\MailNotifier;
use Arbeaute\Notifications\SilentNotifier;
use Arbeaute\Support\SystemClock;
use Dotenv\Dotenv;

require __DIR__ . '/vendor/autoload.php';

ini_set('display_errors', '0');
date_default_timezone_set('UTC');

Dotenv::createImmutable(__DIR__)->safeLoad();

$config = Config::fromEnvironment();
$clock = new SystemClock();
// Une seule connexion par requête, partagée par l'API et la file d'e-mails.
$connection = null;
$connect = static function () use (&$connection): PDO {
    return $connection ??= Database::connect(DatabaseConfig::fromEnvironment(), persistent: true);
};
$notifier = $config->emailsEnabled() ? new MailNotifier($connect, $config, $clock) : new SilentNotifier();

ApplicationFactory::create(new Services($config, $connect, $clock, $notifier))->run();

// Les e-mails partent une fois la réponse rendue : la personne voit sa
// confirmation sans attendre le SMTP, et une panne d'envoi ne casse rien.
// Ce qui ne part pas ici (débit, erreur) est repris par `cron.php outbox`.
if ($notifier instanceof MailNotifier && $notifier->hasQueued()) {
    if (function_exists('litespeed_finish_request')) {
        litespeed_finish_request();
    } elseif (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    }
    try {
        Outbox::drain($connect(), new SmtpMailer($config), $config, $clock->now(), 5);
    } catch (Throwable) {
        // Le cron reprendra.
    }
}
