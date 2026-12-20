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
        /** `public_html/media/uploads` ; vide : à côté du dossier de l'API. */
        public string $mediaRoot = '',
        /** Jeton GitHub de la publication automatique ; vide : rien n'est lancé. */
        public string $githubDispatchToken = '',
        public string $githubRepository = 'henchoznoe/ArbeauteV2',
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
            mediaRoot: Env::get('MEDIA_ROOT') ?? '',
            githubDispatchToken: Env::get('GITHUB_DISPATCH_TOKEN') ?? '',
            githubRepository: Env::get('GITHUB_REPOSITORY') ?? 'henchoznoe/ArbeauteV2',
        );
    }

    /** L'API est dans `public_html/api` : les fichiers envoyés vont dans `public_html/media/uploads`. */
    public function mediaDirectory(): string
    {
        return $this->mediaRoot !== '' ? rtrim($this->mediaRoot, '/') : dirname(__DIR__, 2) . '/media/uploads';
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
