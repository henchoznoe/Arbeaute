<?php

declare(strict_types=1);

namespace Arbeaute;

/**
 * Configuration lue une fois au démarrage. Les variables manquantes
 * prennent une valeur de production sûre plutôt que de laisser l'API
 * démarrer dans un état ambigu.
 */
final readonly class Config
{
    public function __construct(
        public string $environment,
        public string $siteOrigin,
        public string $version,
    ) {
    }

    public static function fromEnvironment(): self
    {
        return new self(
            environment: self::read('APP_ENV', 'production'),
            siteOrigin: self::read('SITE_ORIGIN', 'https://arbeaute-bulle.ch'),
            version: self::read('APP_VERSION', 'dev'),
        );
    }

    public function isProduction(): bool
    {
        return $this->environment === 'production';
    }

    private static function read(string $name, string $default): string
    {
        $value = getenv($name);
        if (is_string($value) && $value !== '') {
            return $value;
        }

        $fromDotenv = $_ENV[$name] ?? null;

        return is_string($fromDotenv) && $fromDotenv !== '' ? $fromDotenv : $default;
    }
}
