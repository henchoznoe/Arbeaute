<?php

declare(strict_types=1);

use Arbeaute\Config;
use Arbeaute\Database\Database;
use Arbeaute\Database\DatabaseConfig;
use Arbeaute\Http\ApplicationFactory;
use Arbeaute\Http\Services;
use Arbeaute\Notifications\SilentNotifier;
use Arbeaute\Support\SystemClock;
use Dotenv\Dotenv;

require __DIR__ . '/vendor/autoload.php';

ini_set('display_errors', '0');
date_default_timezone_set('UTC');

Dotenv::createImmutable(__DIR__)->safeLoad();

$services = new Services(
    Config::fromEnvironment(),
    static fn (): PDO => Database::connect(DatabaseConfig::fromEnvironment()),
    new SystemClock(),
    new SilentNotifier(),
);

ApplicationFactory::create($services)->run();
