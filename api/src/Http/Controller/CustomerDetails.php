<?php

declare(strict_types=1);

namespace Arbeaute\Http\Controller;

use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use Arbeaute\Http\Input;
use Arbeaute\Http\InvalidInput;
use Arbeaute\Reservation\Identity;
use InvalidArgumentException;
use PDO;

/**
 * Les coordonnées d'une réservation publique. Le nom et le téléphone sont
 * facultatifs dans la requête : un client déjà connu ne les ressaisit pas, et
 * le serveur les reprend de sa fiche — sans qu'ils aient jamais transité par
 * le navigateur.
 */
final readonly class CustomerDetails
{
    /** @var list<string> */
    public const array FIELDS = ['firstName', 'lastName', 'email', 'phone', 'comment', 'consent'];

    public function __construct(
        public string $email,
        public ?string $firstName,
        public string $lastName,
        public string $phone,
        public ?string $comment,
        public ?string $knownCustomerId,
        public ?int $knownIdentityVersion,
    ) {
    }

    /** @throws InvalidInput le champ fautif, `email` ou `phone` compris */
    public static function read(Input $input, PDO $pdo): self
    {
        $firstName = $input->optionalString('firstName', 100);
        $lastName = $input->optionalString('lastName', 100);
        $phone = $input->optionalString('phone', 40);
        $comment = $input->optionalString('comment', 1000);
        $input->consent();
        $input->honeypot();
        try {
            $email = Identity::normalizeEmail($input->string('email', 254));
        } catch (InvalidArgumentException) {
            throw new InvalidInput('email');
        }

        $known = Sql::rows($pdo, 'SELECT id, identityVersion, firstName, lastName, phone FROM customer WHERE emailNormalized = ? AND anonymizedAt IS NULL', [$email])[0] ?? null;
        $lastName ??= $known === null ? null : Row::string($known, 'lastName');
        $firstName ??= $known === null ? null : Row::nullableString($known, 'firstName');
        $phone ??= $known === null ? null : Row::string($known, 'phone');
        if ($lastName === null || $phone === null) {
            throw new InvalidInput($lastName === null ? 'lastName' : 'phone');
        }
        try {
            $phone = Identity::normalizePhone($phone);
        } catch (InvalidArgumentException) {
            throw new InvalidInput('phone');
        }

        return new self($email, $firstName, $lastName, $phone, $comment, $known === null ? null : Row::string($known, 'id'), $known === null ? null : Row::int($known, 'identityVersion'));
    }
}
