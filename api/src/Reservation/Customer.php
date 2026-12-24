<?php

declare(strict_types=1);

namespace Arbeaute\Reservation;

use Arbeaute\Database\Row;

final readonly class Customer
{
    public function __construct(
        public string $id,
        public int $identityVersion,
        public ?string $firstName,
        public string $lastName,
        public string $email,
        public string $phone,
        public bool $remindersEnabled,
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            Row::string($row, 'id'),
            Row::int($row, 'identityVersion'),
            Row::nullableString($row, 'firstName'),
            Row::string($row, 'lastName'),
            Row::string($row, 'email'),
            Row::string($row, 'phone'),
            Row::bool($row, 'remindersEnabled'),
        );
    }
}
