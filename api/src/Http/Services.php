<?php

declare(strict_types=1);

namespace Arbeaute\Http;

use Arbeaute\Config;
use Arbeaute\Http\Session\Sessions;
use Arbeaute\Mail\Mailer;
use Arbeaute\Mail\SmtpMailer;
use Arbeaute\Media\MediaStore;
use Arbeaute\Notifications\Notifier;
use Arbeaute\Security\LoginCodes;
use Arbeaute\Security\RateLimiter;
use Arbeaute\Support\Clock;
use Closure;
use PDO;

/**
 * Ce dont les actions ont besoin. La connexion n'est ouverte qu'à la première
 * requête qui la demande : le contrôle de santé n'en a pas besoin.
 */
final class Services
{
    private ?PDO $pdo = null;

    /** @param Closure(): PDO $connect */
    public function __construct(
        public readonly Config $config,
        private readonly Closure $connect,
        public readonly Clock $clock,
        public readonly Notifier $notifier,
        /** Remplacé par un double dans les tests ; sinon le SMTP configuré. */
        private readonly ?Mailer $mailer = null,
    ) {
    }

    public function mailer(): Mailer
    {
        return $this->mailer ?? new SmtpMailer($this->config);
    }

    public function pdo(): PDO
    {
        return $this->pdo ??= ($this->connect)();
    }

    public function sessions(): Sessions
    {
        return new Sessions($this->config->adminSessionSecret, $this->config->customerSessionSecret, $this->config->isProduction(), $this->clock, $this->config->adminPassword(...));
    }

    public function media(): MediaStore
    {
        return new MediaStore($this->config->mediaDirectory());
    }

    public function loginCodes(): LoginCodes
    {
        return new LoginCodes($this->pdo(), $this->config->customerSessionSecret);
    }

    public function rateLimiter(): RateLimiter
    {
        return new RateLimiter($this->pdo(), $this->config->adminSessionSecret);
    }
}
