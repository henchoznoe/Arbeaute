<?php

declare(strict_types=1);

namespace Arbeaute;

/**
 * Configuration lue une fois au démarrage. Un secret manquant ne fait pas
 * tomber l'API : il désactive ce qui en dépend (une session signée avec un
 * secret de moins de 32 caractères n'est jamais acceptée).
 */
final readonly class Config
{
    public function __construct(
        public string $environment,
        public string $siteOrigin,
        public string $version,
        public string $adminSessionSecret = '',
        public string $customerSessionSecret = '',
        public string $adminPassword = '',
        /** Hôte SMTP : sans lui, aucun e-mail ne part et le site le dit. */
        public string $mailHost = '',
    ) {
    }

    public static function fromEnvironment(): self
    {
        return new self(
            environment: Env::get('APP_ENV') ?? 'production',
            siteOrigin: Env::get('SITE_ORIGIN') ?? 'https://www.arbeaute-bulle.ch',
            version: Env::get('APP_VERSION') ?? 'dev',
            adminSessionSecret: Env::get('ADMIN_SESSION_SECRET') ?? '',
            customerSessionSecret: Env::get('CUSTOMER_SESSION_SECRET') ?? '',
            adminPassword: Env::get('ADMIN_PASSWORD') ?? '',
            mailHost: Env::get('MAIL_HOST') ?? '',
        );
    }

    public function emailsEnabled(): bool
    {
        return $this->mailHost !== '';
    }

    public function isProduction(): bool
    {
        return $this->environment === 'production';
    }
}
