<?php

declare(strict_types=1);

namespace Arbeaute\Reservation;

use Arbeaute\Audit\Audit;
use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use Arbeaute\Database\Transaction;
use Arbeaute\Support\Id;
use DateTimeImmutable;
use Normalizer;
use PDO;

/** Port de `lib/reservation/customers.ts`. */
final class Customers
{
    private const string COLUMNS = 'id, identityVersion, firstName, lastName, email, phone, remindersEnabled';

    /** « Léa  Müller » → « lea muller » : la clé de recherche, sans accents. */
    public static function searchName(?string $firstName, string $lastName): string
    {
        $name = implode(' ', array_filter([$firstName, $lastName], static fn (?string $part): bool => $part !== null && $part !== ''));
        $decomposed = Normalizer::normalize($name, Normalizer::FORM_KD);
        $stripped = preg_replace('/[\p{Mn}\p{Sk}]/u', '', is_string($decomposed) ? $decomposed : $name) ?? $name;

        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($stripped)) ?? '');
    }

    /**
     * Rattache une identité à partir de son e-mail seul. Arzu peut ainsi corriger
     * le nom et le téléphone ; le site public, jamais : rien ne prouve que qui
     * réserve est la personne de cette adresse. L'index unique sur
     * `emailNormalized` rend l'écriture atomique, même pour deux réservations
     * simultanées depuis la même adresse.
     */
    public static function upsert(PDO $pdo, ?string $firstName, string $lastName, string $email, string $phone, string $actorType = 'CUSTOMER'): Customer
    {
        $emailNormalized = Identity::normalizeEmail($email);
        $phoneNormalized = Identity::normalizePhone($phone);
        $first = $firstName !== null && trim($firstName) !== '' ? trim($firstName) : null;
        $last = trim($lastName);
        $searchName = self::searchName($firstName, $lastName);

        $existing = Sql::rows($pdo, 'SELECT id, firstName, lastName, phoneNormalized FROM customer WHERE emailNormalized = ? FOR UPDATE', [$emailNormalized])[0] ?? null;

        if ($existing !== null && $actorType !== 'ADMIN') {
            Sql::run($pdo, 'UPDATE customer SET lastSeenAt = CURRENT_TIMESTAMP(3) WHERE emailNormalized = ?', [$emailNormalized]);

            return self::byEmail($pdo, $emailNormalized);
        }

        Sql::run(
            $pdo,
            'INSERT INTO customer (id, firstName, lastName, searchName, email, emailNormalized, phone, phoneNormalized)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE firstName = VALUES(firstName), lastName = VALUES(lastName), searchName = VALUES(searchName),
               email = VALUES(email), phone = VALUES(phone), phoneNormalized = VALUES(phoneNormalized), lastSeenAt = CURRENT_TIMESTAMP(3)',
            [Id::generate(), $first, $last, $searchName, $emailNormalized, $emailNormalized, $phoneNormalized, $phoneNormalized],
        );
        $customer = self::byEmail($pdo, $emailNormalized);

        $nameChanged = $existing !== null && (Row::nullableString($existing, 'firstName') !== $first || Row::string($existing, 'lastName') !== $last);
        $phoneChanged = $existing !== null && Row::string($existing, 'phoneNormalized') !== $phoneNormalized;

        // Renouveler lastSeenAt ne doit pas encombrer l'activité d'Arzu.
        if ($existing === null || $nameChanged || $phoneChanged) {
            $after = null;
            if ($existing !== null) {
                $after = [];
                if ($nameChanged) {
                    $after['nameChanged'] = true;
                }
                if ($phoneChanged) {
                    $after['phoneChanged'] = true;
                }
            }
            Audit::write(
                $pdo,
                $actorType,
                $actorType === 'ADMIN' ? 'admin' : $customer->id,
                'CUSTOMER',
                $customer->id,
                $existing === null ? 'CREATED' : 'UPDATED',
                after: $after,
            );
        }

        return $customer;
    }

    /**
     * Ce qu'une personne corrige elle-même depuis « Mes rendez-vous ». Les
     * rendez-vous à venir suivent, les passés gardent les coordonnées d'alors.
     * Le trigger ferme les sessions : l'appelant en rouvre une.
     *
     * @param array{phone?: string, email?: string, remindersEnabled?: bool} $changes normalisés
     * @return Customer|null `null` si l'adresse sert déjà à quelqu'un d'autre
     */
    public static function updateOwn(PDO $pdo, Customer $customer, array $changes, DateTimeImmutable $now): ?Customer
    {
        return Transaction::run($pdo, static function (PDO $pdo) use ($customer, $changes, $now): ?Customer {
            $current = Sql::rows($pdo, 'SELECT emailNormalized, phoneNormalized, remindersEnabled FROM customer WHERE id = ? FOR UPDATE', [$customer->id])[0] ?? [];
            $email = $changes['email'] ?? Row::string($current, 'emailNormalized');
            $phone = $changes['phone'] ?? Row::string($current, 'phoneNormalized');
            $reminders = $changes['remindersEnabled'] ?? Row::bool($current, 'remindersEnabled');
            if (Sql::int($pdo, 'SELECT COUNT(*) FROM customer WHERE emailNormalized = ? AND id <> ?', [$email, $customer->id]) > 0) {
                return null;
            }
            $changed = array_filter([
                'emailChanged' => $email !== Row::string($current, 'emailNormalized'),
                'phoneChanged' => $phone !== Row::string($current, 'phoneNormalized'),
                'remindersChanged' => $reminders !== Row::bool($current, 'remindersEnabled'),
            ]);
            if ($changed !== []) {
                Sql::run($pdo, 'UPDATE customer SET email = ?, emailNormalized = ?, phone = ?, phoneNormalized = ?, remindersEnabled = ? WHERE id = ?', [$email, $email, $phone, $phone, $reminders ? 1 : 0, $customer->id]);
                Sql::run($pdo, "UPDATE appointment SET customerEmail = ?, customerPhone = ? WHERE customerId = ? AND status = 'CONFIRMED' AND startsAt >= ?", [$email, $phone, $customer->id, LocalTime::toDatabase($now)]);
                Audit::write($pdo, 'CUSTOMER', $customer->id, 'CUSTOMER', $customer->id, 'UPDATED', after: $changed);
            }

            return self::find($pdo, $customer->id);
        });
    }

    private static function byEmail(PDO $pdo, string $emailNormalized): Customer
    {
        return Customer::fromRow(Sql::rows($pdo, 'SELECT ' . self::COLUMNS . ' FROM customer WHERE emailNormalized = ?', [$emailNormalized])[0] ?? []);
    }

    /**
     * `anonymizedAt` fait partie de la condition : un client dont les
     * coordonnées viennent d'être effacées ne rouvre aucun espace personnel,
     * même avec un cookie encore valide.
     */
    public static function findForSession(PDO $pdo, string $subject, int $version): ?Customer
    {
        $row = Sql::rows($pdo, 'SELECT ' . self::COLUMNS . ' FROM customer WHERE id = ? AND identityVersion = ? AND anonymizedAt IS NULL', [$subject, $version])[0] ?? null;

        return $row === null ? null : Customer::fromRow($row);
    }

    public static function find(PDO $pdo, string $id): ?Customer
    {
        $row = Sql::rows($pdo, 'SELECT ' . self::COLUMNS . ' FROM customer WHERE id = ?', [$id])[0] ?? null;

        return $row === null ? null : Customer::fromRow($row);
    }
}
