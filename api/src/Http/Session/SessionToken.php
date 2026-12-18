<?php

declare(strict_types=1);

namespace Arbeaute\Http\Session;

use JsonException;

/**
 * Port exact de `lib/core/session.ts` : même charge utile, même encodage, même
 * signature HMAC-SHA256. Un jeton émis par la version Next.js reste lisible
 * ici avec le même secret, et inversement.
 */
final class SessionToken
{
    /** @return non-empty-string */
    public static function create(string $kind, string $subject, int $version, int $ttlSeconds, string $secret, int $nowMs): string
    {
        $issuedAt = intdiv($nowMs, 1000);
        // L'ordre des clés est celui de JSON.stringify dans la version Next.js.
        $payload = json_encode([
            'kind' => $kind,
            'subject' => $subject,
            'version' => $version,
            'issuedAt' => $issuedAt,
            'expiresAt' => $issuedAt + $ttlSeconds,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $encoded = self::encode($payload);

        return $encoded . '.' . self::encode(hash_hmac('sha256', $encoded, $secret, true));
    }

    /** @return array{kind: string, subject: string, version: int, issuedAt: int, expiresAt: int}|null */
    public static function verify(?string $token, string $secret, string $expectedKind, int $nowMs): ?array
    {
        if ($token === null || $token === '' || strlen($secret) < 32) {
            return null;
        }
        $parts = explode('.', $token);
        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            return null;
        }
        [$encoded, $signature] = $parts;
        $expected = self::encode(hash_hmac('sha256', $encoded, $secret, true));
        if (!hash_equals($expected, $signature)) {
            return null;
        }

        try {
            $payload = json_decode(self::decode($encoded), true, 4, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }
        if (!is_array($payload)) {
            return null;
        }
        $now = intdiv($nowMs, 1000);
        $kind = $payload['kind'] ?? null;
        $subject = $payload['subject'] ?? null;
        $version = $payload['version'] ?? null;
        $issuedAt = $payload['issuedAt'] ?? null;
        $expiresAt = $payload['expiresAt'] ?? null;
        if ($kind !== $expectedKind || !is_string($subject) || $subject === '' || !is_int($version) || !is_int($issuedAt) || !is_int($expiresAt)
            || $issuedAt > $now + 60 || $expiresAt <= $now) {
            return null;
        }

        return ['kind' => $kind, 'subject' => $subject, 'version' => $version, 'issuedAt' => $issuedAt, 'expiresAt' => $expiresAt];
    }

    private static function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    private static function decode(string $value): string
    {
        $decoded = base64_decode(strtr($value, '-_', '+/'), true);

        return $decoded === false ? '' : $decoded;
    }
}
