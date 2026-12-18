<?php

declare(strict_types=1);

use Arbeaute\Config;
use Arbeaute\Http\ApplicationFactory;
use Dotenv\Dotenv;

require __DIR__ . '/vendor/autoload.php';

ini_set('display_errors', '0');
date_default_timezone_set('UTC');

Dotenv::createImmutable(__DIR__)->safeLoad();

ApplicationFactory::create(Config::fromEnvironment())->run();
