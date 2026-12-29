<?php

declare(strict_types=1);

namespace Arbeaute;

use Arbeaute\Admin\AdminAccount;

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
        public string $adminPasswordArzu = '',
        public string $adminPasswordNoe = '',
        /** Hôte SMTP : sans lui, aucun e-mail ne part et le site le dit. */
        public string $mailHost = '',
        /** `public_html/media/uploads` ; vide : à côté du dossier de l'API. */
        public string $mediaRoot = '',
        /** Jeton GitHub de la publication automatique ; vide : rien n'est lancé. */
        public string $githubDispatchToken = '',
        public string $githubRepository = 'henchoznoe/Arbeaute',
        public int $mailPort = 465,
        public string $mailUser = '',
        public string $mailPassword = '',
        /** `ssl` (465, Hostinger), `tls` (587) ou vide (Mailpit). */
        public string $mailEncryption = 'ssl',
        public string $mailFrom = 'noreply@arbeaute-bulle.ch',
        /** La boîte d'Arzu : réponses des clientes, demandes et bilan du dimanche. */
        public string $adminNotificationEmail = '',
        /** Plafonds d'envoi du SMTP Hostinger, relevés dans hPanel. */
        public int $mailDailyLimit = 100,
        public int $mailPerMinute = 10,
        /** Dossier privé des sauvegardes, hors de `public_html`. */
        public string $backupDirectory = '',
        /**
         * Recette sur une copie de la production : tout message part à cette
         * adresse, jamais aux vraies clientes. Vide en production.
         */
        public string $mailRedirectTo = '',
        /** `public_html` ; vide : le dossier au-dessus de l'API. */
        public string $webRoot = '',
    ) {
    }

    public static function fromEnvironment(): self
    {
        return new self(
            environment: Env::get('APP_ENV') ?? 'production',
            siteOrigin: Env::get('SITE_ORIGIN') ?? 'https://www.arbeaute-bulle.ch',
            version: Env::get('APP_VERSION') ?? self::publishedRelease(dirname(__DIR__, 2)),
            adminSessionSecret: Env::get('ADMIN_SESSION_SECRET') ?? '',
            customerSessionSecret: Env::get('CUSTOMER_SESSION_SECRET') ?? '',
            adminPasswordArzu: Env::get('ADMIN_PASSWORD_ARZU') ?? '',
            adminPasswordNoe: Env::get('ADMIN_PASSWORD_NOE') ?? '',
            mailHost: Env::get('MAIL_HOST') ?? '',
            mediaRoot: Env::get('MEDIA_ROOT') ?? '',
            githubDispatchToken: Env::get('GITHUB_DISPATCH_TOKEN') ?? '',
            githubRepository: Env::get('GITHUB_REPOSITORY') ?? 'henchoznoe/Arbeaute',
            mailPort: (int) (Env::get('MAIL_PORT') ?? '465'),
            mailUser: Env::get('MAIL_USER') ?? '',
            mailPassword: Env::get('MAIL_PASSWORD') ?? '',
            mailEncryption: Env::get('MAIL_ENCRYPTION') ?? (Env::get('MAIL_PORT') === '587' ? 'tls' : ((Env::get('MAIL_PORT') ?? '465') === '465' ? 'ssl' : '')),
            mailFrom: Env::get('MAIL_FROM') ?? 'noreply@arbeaute-bulle.ch',
            adminNotificationEmail: Env::get('ADMIN_NOTIFICATION_EMAIL') ?? '',
            mailDailyLimit: (int) (Env::get('MAIL_DAILY_LIMIT') ?? '100'),
            mailPerMinute: (int) (Env::get('MAIL_PER_MINUTE') ?? '10'),
            backupDirectory: Env::get('BACKUP_DIRECTORY') ?? '',
            mailRedirectTo: Env::get('MAIL_REDIRECT_TO') ?? '',
        );
    }

    /** La release en ligne, écrite par `remote-release.sh` à la racine web ; `dev` sans déploiement. */
    public static function publishedRelease(string $webRoot): string
    {
        $file = "{$webRoot}/deployment-version.txt";

        return is_file($file) ? trim((string) file_get_contents($file)) : 'dev';
    }

    /** Par défaut `domains/<domaine>/backups`, à côté de `public_html` et hors de portée du web. */
    public function backupPath(): string
    {
        return $this->backupDirectory !== '' ? rtrim($this->backupDirectory, '/') : dirname(__DIR__, 3) . '/backups';
    }

    /** L'API est dans `public_html/api` : les fichiers envoyés vont dans `public_html/media/uploads`. */
    public function mediaDirectory(): string
    {
        return $this->mediaRoot !== '' ? rtrim($this->mediaRoot, '/') : dirname(__DIR__, 2) . '/media/uploads';
    }

    /** La racine du site, où vivent les pages prérendues. */
    public function webDirectory(): string
    {
        return $this->webRoot !== '' ? rtrim($this->webRoot, '/') : dirname(__DIR__, 2);
    }

    /** Vide si le mot de passe manque ou est trop court : cette personne n'entre pas. */
    public function adminPassword(AdminAccount $account): string
    {
        $password = match ($account) {
            AdminAccount::Arzu => $this->adminPasswordArzu,
            AdminAccount::Noe => $this->adminPasswordNoe,
        };

        return strlen($password) < 12 ? '' : $password;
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
