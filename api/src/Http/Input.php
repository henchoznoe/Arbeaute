<?php

declare(strict_types=1);

namespace Arbeaute\Http;

use DateTimeImmutable;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Lecture validée d'un corps JSON, à la place des schémas Zod des actions
 * serveur. Chaque refus nomme le champ, pour que l'action décide si c'est une
 * coordonnée à corriger ou une requête à rejeter.
 */
final readonly class Input
{
    /** @param array<string, mixed> $values */
    private function __construct(private array $values)
    {
    }

    public static function from(ServerRequestInterface $request): self
    {
        $body = $request->getParsedBody();
        $values = [];
        if (is_array($body)) {
            foreach ($body as $key => $value) {
                $values[(string) $key] = $value;
            }
        }

        return new self($values);
    }

    /** La valeur telle que reçue, pour une structure que l'appelant valide lui-même. */
    public function value(string $field): mixed
    {
        return $this->values[$field] ?? null;
    }

    /** Une chaîne vide ou absente vaut `null` ; au-delà de `max` caractères, refus. */
    public function optionalString(string $field, int $max): ?string
    {
        $value = $this->values[$field] ?? null;
        if ($value === null) {
            return null;
        }
        if (!is_string($value)) {
            throw new InvalidInput($field);
        }
        $trimmed = trim($value);
        if (mb_strlen($trimmed) > $max) {
            throw new InvalidInput($field);
        }

        return $trimmed === '' ? null : $trimmed;
    }

    /** Un secret tel que saisi : ni rogné, ni vide. */
    public function secret(string $field, int $max): string
    {
        $value = $this->values[$field] ?? null;
        if (!is_string($value) || $value === '' || strlen($value) > $max) {
            throw new InvalidInput($field);
        }

        return $value;
    }

    public function string(string $field, int $max): string
    {
        return $this->optionalString($field, $max) ?? throw new InvalidInput($field);
    }

    public function bool(string $field): bool
    {
        $value = $this->values[$field] ?? false;

        return is_bool($value) ? $value : throw new InvalidInput($field);
    }

    public function int(string $field): int
    {
        $value = $this->values[$field] ?? null;
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && preg_match('/^-?\d{1,9}$/', $value) === 1) {
            return (int) $value;
        }

        throw new InvalidInput($field);
    }

    /** Le consentement doit valoir `true`, littéralement. */
    public function consent(): void
    {
        if (($this->values['consent'] ?? null) !== true) {
            throw new InvalidInput('consent');
        }
    }

    /** Le champ piège des robots doit rester vide. */
    public function honeypot(): void
    {
        $value = $this->values['website'] ?? null;
        if ($value !== null && $value !== '') {
            throw new InvalidInput('website');
        }
    }

    /** Un instant ISO 8601 avec fuseau explicite, comme `z.iso.datetime({ offset: true })`. */
    public function instant(string $field): DateTimeImmutable
    {
        return self::parseInstant($this->values[$field] ?? null, $field);
    }

    public static function parseInstant(mixed $value, string $field): DateTimeImmutable
    {
        if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2}(\.\d{1,9})?)?(Z|[+-]\d{2}:?\d{2})$/', $value) !== 1) {
            throw new InvalidInput($field);
        }
        try {
            return new DateTimeImmutable($value);
        } catch (\Exception) {
            throw new InvalidInput($field);
        }
    }
}
