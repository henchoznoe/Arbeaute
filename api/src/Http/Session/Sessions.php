<?php

declare(strict_types=1);

namespace Arbeaute\Http\Session;

use Arbeaute\Admin\AdminAccount;
use Arbeaute\Support\Clock;
use Arbeaute\Reservation\LocalTime;
use Closure;
use DateTimeImmutable;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Les deux sessions du site, mêmes noms de cookies que la version Next.js. Le cookie client porte l'identifiant opaque du client,
 * jamais une coordonnée ; `identityVersion` l'invalide dès qu'une adresse ou
 * un téléphone change.
 */
final readonly class Sessions
{
    public const string ADMIN_COOKIE = 'arbeaute_admin_session';
    public const string CUSTOMER_COOKIE = 'arbeaute_customer_session';
    public const int ADMIN_TTL = 30 * 24 * 60 * 60;
    /** L'adresse étant prouvée par un code ou un lien, l'appareil reste reconnu. */
    public const int CUSTOMER_TTL = 30 * 24 * 60 * 60;
    /** Au-delà, le lien d'un e-mail ne suffit plus : la page demande un code. */
    private const int LINK_TTL = 30 * 24 * 60 * 60;

    /** @param Closure(AdminAccount): string $adminPassword vide quand l'accès est fermé */
    public function __construct(
        private string $adminSecret,
        private string $customerSecret,
        private bool $secureCookies,
        private Clock $clock,
        private Closure $adminPassword,
    ) {
    }

    /** @return array{subject: string, version: int}|null */
    public function customer(ServerRequestInterface $request): ?array
    {
        $payload = SessionToken::verify(self::cookie($request, self::CUSTOMER_COOKIE), $this->customerSecret, 'customer', $this->nowMs());

        return $payload === null ? null : ['subject' => $payload['subject'], 'version' => $payload['version']];
    }

    /** La personne connectée à l'administration ; un nouveau mot de passe ferme ses sessions. */
    public function admin(ServerRequestInterface $request): ?AdminAccount
    {
        $payload = SessionToken::verify(self::cookie($request, self::ADMIN_COOKIE), $this->adminSecret, 'admin', $this->nowMs());
        $account = $payload === null ? null : AdminAccount::tryFrom($payload['subject']);

        return $payload !== null && $account !== null && ($this->adminPassword)($account) !== '' && $payload['version'] === $this->passwordVersion($account) ? $account : null;
    }

    public function isAdmin(ServerRequestInterface $request): bool
    {
        return $this->admin($request) !== null;
    }

    /** Une empreinte à clé : le jeton est lisible, il ne doit rien dire du mot de passe. */
    private function passwordVersion(AdminAccount $account): int
    {
        return (int) hexdec(substr(hash_hmac('sha256', "{$account->value}:" . ($this->adminPassword)($account), $this->adminSecret), 0, 8));
    }

    /** Le jeton des liens envoyés par e-mail ; d'un autre genre que la session, il ne la remplace pas. */
    public static function linkToken(string $customerId, int $identityVersion, string $secret, DateTimeImmutable $now): string
    {
        return SessionToken::create('customer-link', $customerId, $identityVersion, self::LINK_TTL, $secret, LocalTime::toMilliseconds($now));
    }

    /** @return array{subject: string, version: int}|null */
    public function customerFromLink(string $token): ?array
    {
        $payload = SessionToken::verify($token, $this->customerSecret, 'customer-link', $this->nowMs());

        return $payload === null ? null : ['subject' => $payload['subject'], 'version' => $payload['version']];
    }

    public function withCustomer(ResponseInterface $response, string $customerId, int $identityVersion): ResponseInterface
    {
        $token = SessionToken::create('customer', $customerId, $identityVersion, self::CUSTOMER_TTL, $this->customerSecret, $this->nowMs());

        return $response->withAddedHeader('Set-Cookie', $this->cookieHeader(self::CUSTOMER_COOKIE, $token, self::CUSTOMER_TTL));
    }

    public function withAdmin(ResponseInterface $response, AdminAccount $account): ResponseInterface
    {
        $token = SessionToken::create('admin', $account->value, $this->passwordVersion($account), self::ADMIN_TTL, $this->adminSecret, $this->nowMs());

        return $response->withAddedHeader('Set-Cookie', $this->cookieHeader(self::ADMIN_COOKIE, $token, self::ADMIN_TTL));
    }

    public function withoutCustomer(ResponseInterface $response): ResponseInterface
    {
        return $response->withAddedHeader('Set-Cookie', $this->cookieHeader(self::CUSTOMER_COOKIE, '', 0));
    }

    public function withoutAdmin(ResponseInterface $response): ResponseInterface
    {
        return $response->withAddedHeader('Set-Cookie', $this->cookieHeader(self::ADMIN_COOKIE, '', 0));
    }

    private function cookieHeader(string $name, string $value, int $maxAge): string
    {
        return sprintf('%s=%s; Path=/; Max-Age=%d; HttpOnly; SameSite=Lax%s', $name, $value, $maxAge, $this->secureCookies ? '; Secure' : '');
    }

    private function nowMs(): int
    {
        return LocalTime::toMilliseconds($this->clock->now());
    }

    private static function cookie(ServerRequestInterface $request, string $name): ?string
    {
        $value = $request->getCookieParams()[$name] ?? null;

        return is_string($value) ? $value : null;
    }
}
