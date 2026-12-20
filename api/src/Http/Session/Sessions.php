<?php

declare(strict_types=1);

namespace Arbeaute\Http\Session;

use Arbeaute\Support\Clock;
use Arbeaute\Reservation\LocalTime;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Les deux sessions du site, mêmes noms de cookies et mêmes durées que la
 * version Next.js. Le cookie client porte l'identifiant opaque du client,
 * jamais une coordonnée ; `identityVersion` l'invalide dès qu'une adresse ou
 * un téléphone change.
 */
final readonly class Sessions
{
    public const string ADMIN_COOKIE = 'arbeaute_admin_session';
    public const string CUSTOMER_COOKIE = 'arbeaute_customer_session';
    public const int ADMIN_TTL = 30 * 24 * 60 * 60;
    public const int CUSTOMER_TTL = 15 * 60;

    public function __construct(
        private string $adminSecret,
        private string $customerSecret,
        private bool $secureCookies,
        private Clock $clock,
    ) {
    }

    /** @return array{subject: string, version: int}|null */
    public function customer(ServerRequestInterface $request): ?array
    {
        $payload = SessionToken::verify(self::cookie($request, self::CUSTOMER_COOKIE), $this->customerSecret, 'customer', $this->nowMs());

        return $payload === null ? null : ['subject' => $payload['subject'], 'version' => $payload['version']];
    }

    public function isAdmin(ServerRequestInterface $request): bool
    {
        return SessionToken::verify(self::cookie($request, self::ADMIN_COOKIE), $this->adminSecret, 'admin', $this->nowMs()) !== null;
    }

    public function withCustomer(ResponseInterface $response, string $customerId, int $identityVersion): ResponseInterface
    {
        $token = SessionToken::create('customer', $customerId, $identityVersion, self::CUSTOMER_TTL, $this->customerSecret, $this->nowMs());

        return $response->withAddedHeader('Set-Cookie', $this->cookieHeader(self::CUSTOMER_COOKIE, $token, self::CUSTOMER_TTL));
    }

    public function withAdmin(ResponseInterface $response): ResponseInterface
    {
        $token = SessionToken::create('admin', 'admin', 1, self::ADMIN_TTL, $this->adminSecret, $this->nowMs());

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
