<?php

declare(strict_types=1);

namespace Arbeaute\Reservation;

use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use Arbeaute\Support\Contact;
use Arbeaute\Support\French;
use DateTimeImmutable;
use PDO;

/**
 * « Télécharger mes données » : un texte que tout le monde sait ouvrir. Les
 * notes d'Arzu n'y sont pas, comme l'annonce la politique de confidentialité ;
 * le fichier dit comment les demander.
 */
final class CustomerData
{
    private const array APPOINTMENT_STATES = ['CONFIRMED' => 'Confirmé', 'CANCELLED' => 'Annulé', 'COMPLETED' => 'Terminé', 'NO_SHOW' => 'Absence'];
    private const array REQUEST_STATES = ['PENDING' => 'En attente', 'ACCEPTED' => 'Acceptée', 'DECLINED' => 'Refusée', 'WITHDRAWN' => 'Retirée', 'EXPIRED' => 'Restée sans réponse'];

    public static function text(PDO $pdo, Customer $customer, DateTimeImmutable $now): string
    {
        $appointments = Sql::rows(
            $pdo,
            'SELECT a.startsAt, a.serviceNameSnapshot, a.servicePriceCents, a.serviceDurationMinutes, a.status, a.comment, c.name AS categoryName, cp.packageNameSnapshot
               FROM appointment a JOIN service s ON s.id = a.serviceId LEFT JOIN service_category c ON c.id = s.categoryId
               LEFT JOIN package_session ps ON ps.appointmentId = a.id LEFT JOIN customer_package cp ON cp.id = ps.customerPackageId
              WHERE a.customerId = ? ORDER BY a.startsAt DESC, a.id',
            [$customer->id],
        );
        $requests = Sql::rows(
            $pdo,
            'SELECT r.requestedStartsAt AS startsAt, r.serviceNameSnapshot, r.status, r.comment, r.declineReason, c.name AS categoryName
               FROM appointment_request r JOIN service s ON s.id = r.serviceId LEFT JOIN service_category c ON c.id = s.categoryId
              WHERE r.customerId = ? ORDER BY r.requestedStartsAt DESC, r.id',
            [$customer->id],
        );
        $packages = Sql::rows($pdo, 'SELECT packageNameSnapshot, packagePriceCents, sessionCountSnapshot, status, createdAt FROM customer_package WHERE customerId = ? ORDER BY createdAt DESC, id', [$customer->id]);
        $emails = Sql::rows($pdo, 'SELECT subject, recipient, sentAt FROM email_delivery WHERE customerId = ? AND sentAt IS NOT NULL ORDER BY sentAt DESC, id', [$customer->id]);
        $firstSeen = Sql::rows($pdo, 'SELECT firstSeenAt FROM customer WHERE id = ?', [$customer->id])[0] ?? [];

        return implode("\r\n\r\n", [
            'Mes données chez ' . Contact::NAME . ', le ' . French::longDate($now),
            implode("\r\n", [
                'MES COORDONNÉES',
                'Prénom : ' . ($customer->firstName ?? '—'),
                "Nom : {$customer->lastName}",
                "E-mail : {$customer->email}",
                'Téléphone : ' . Identity::formatPhoneForDisplay($customer->phone),
                'Rappels par e-mail : ' . ($customer->remindersEnabled ? 'oui' : 'non'),
                'Première réservation : ' . self::moment($firstSeen, 'firstSeenAt'),
            ]),
            self::section('MES RENDEZ-VOUS', $appointments, static fn (array $row): array => [
                self::moment($row, 'startsAt') . ' : ' . self::service($row),
                Row::int($row, 'serviceDurationMinutes') . ' min, '
                    . (Row::nullableString($row, 'packageNameSnapshot') ?? French::price(Row::int($row, 'servicePriceCents'))) . ', '
                    . mb_strtolower(self::APPOINTMENT_STATES[Row::string($row, 'status')] ?? ''),
                ...self::optional('Votre remarque', Row::nullableString($row, 'comment')),
            ]),
            self::section('MES FORFAITS', $packages, static fn (array $row): array => [
                Row::string($row, 'packageNameSnapshot') . ', pris le ' . French::longDate(LocalTime::fromDatabase(Row::string($row, 'createdAt'))),
                Row::int($row, 'sessionCountSnapshot') . ' séances, ' . French::price(Row::int($row, 'packagePriceCents')) . (Row::string($row, 'status') === 'CANCELLED' ? ', annulé' : ''),
            ]),
            self::section('MES DEMANDES DE DERNIÈRE MINUTE', $requests, static fn (array $row): array => [
                self::moment($row, 'startsAt') . ' : ' . self::service($row),
                self::REQUEST_STATES[Row::string($row, 'status')] ?? '',
                ...self::optional('Votre remarque', Row::nullableString($row, 'comment')),
                ...self::optional('Réponse', Row::nullableString($row, 'declineReason')),
            ]),
            self::section('LES E-MAILS REÇUS', $emails, static fn (array $row): array => [
                self::moment($row, 'sentAt') . ' : ' . Row::string($row, 'subject'),
                'À ' . Row::string($row, 'recipient'),
            ]),
            implode("\r\n", [
                'CE QUI N’EST PAS ICI',
                'Arzu a pu noter une préférence, une allergie ou une remarque sur votre fiche. Pour les lire, les corriger ou les effacer :',
                Contact::EMAIL . ' ou ' . Contact::PHONE,
            ]),
        ]) . "\r\n";
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param callable(array<string, mixed>): list<string> $lines
     */
    private static function section(string $title, array $rows, callable $lines): string
    {
        return $title . "\r\n" . ($rows === [] ? 'Rien' : implode("\r\n\r\n", array_map(static fn (array $row): string => implode("\r\n", $lines($row)), $rows)));
    }

    /** @return list<string> */
    private static function optional(string $label, ?string $value): array
    {
        return $value === null || $value === '' ? [] : ["{$label} : {$value}"];
    }

    /** @param array<string, mixed> $row */
    private static function moment(array $row, string $column): string
    {
        $value = Row::nullableString($row, $column);
        if ($value === null) {
            return '—';
        }
        $instant = LocalTime::fromDatabase($value);

        return French::longDate($instant) . ' à ' . LocalTime::formatSlotTime($instant);
    }

    /** @param array<string, mixed> $row */
    private static function service(array $row): string
    {
        return French::serviceLabel(Row::string($row, 'serviceNameSnapshot'), Row::nullableString($row, 'categoryName'));
    }
}
