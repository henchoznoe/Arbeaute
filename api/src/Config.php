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
            environment: Env::get('APP_ENV') ?? 'production',
            siteOrigin: Env::get('SITE_ORIGIN') ?? 'https://arbeaute-bulle.ch',
            version: Env::get('APP_VERSION') ?? 'dev',
        );
    }

    public function isProduction(): bool
    {
        return $this->environment === 'production';
    }
}
