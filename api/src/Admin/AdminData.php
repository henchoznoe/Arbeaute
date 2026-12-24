<?php

declare(strict_types=1);

namespace Arbeaute\Admin;

use Arbeaute\Audit\Audit;
use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use Arbeaute\Database\Transaction;
use Arbeaute\Packages\PackageRules;
use Arbeaute\Reservation\LocalTime;
use PDO;

/**
 * Port de `lib/admin/data-management.ts` : les téléchargements CSV et
 * l'effacement des coordonnées d'une personne.
 *
 * Les fichiers s'ouvrent dans Excel : BOM UTF-8, point-virgule, CRLF, et toute
 * cellule qui commence par `= + - @` est préfixée d'une apostrophe pour qu'un
 * tableur ne l'exécute pas comme une formule.
 */
final class AdminData
{
    public const int EXPORT_ROW_LIMIT = 10_000;
    public const array STATUSES = ['CONFIRMED', 'CANCELLED', 'COMPLETED', 'NO_SHOW'];

    /** @param array{from: ?string, to: ?string, status: ?string, activityOnly: bool} $filters */
    public static function appointmentsCsv(PDO $pdo, array $filters): string
    {
        $where = [];
        $parameters = [];
        if ($filters['status'] !== null) {
            $where[] = 'a.status = ?';
            $parameters[] = $filters['status'];
        }
        if ($filters['from'] !== null) {
            $where[] = 'a.startsAt >= ?';
            $parameters[] = LocalTime::toDatabase(LocalTime::localDayBounds($filters['from'])['start']);
        }
        if ($filters['to'] !== null) {
            $where[] = 'a.startsAt < ?';
            $parameters[] = LocalTime::toDatabase(LocalTime::localDayBounds($filters['to'])['end']);
        }
        $rows = Sql::rows(
            $pdo,
            'SELECT a.*, c.name AS categoryName, rp.packagePriceCents AS recognisedPriceCents, ps.customerPackageId
             FROM appointment a
             LEFT JOIN service s ON s.id = a.serviceId
             LEFT JOIN service_category c ON c.id = s.categoryId
             LEFT JOIN customer_package rp ON rp.revenueAppointmentId = a.id
             LEFT JOIN package_session ps ON ps.appointmentId = a.id'
            . ($where === [] ? '' : ' WHERE ' . implode(' AND ', $where))
            . ' ORDER BY a.startsAt, a.id' . ($filters['activityOnly'] ? '' : ' LIMIT ' . self::EXPORT_ROW_LIMIT),
            $parameters,
        );
        $activityOnly = $filters['activityOnly'];
        $columns = [
            'id' => static fn (array $row): string => Row::string($row, 'id'),
            'statut' => static fn (array $row): string => Row::string($row, 'status'),
            'source' => static fn (array $row): string => Row::string($row, 'source'),
            'debut' => static fn (array $row): string => self::local(Row::string($row, 'startsAt')),
            'fin' => static fn (array $row): string => self::local(Row::string($row, 'endsAt')),
            // Le groupe dans sa propre colonne : un tableur trie et filtre dessus.
            'groupe' => static fn (array $row): string => Row::nullableString($row, 'categoryName') ?? '',
            'prestation' => static fn (array $row): string => Row::string($row, 'serviceNameSnapshot'),
            ($activityOnly ? 'tarif_chf' : 'prix_chf') => static fn (array $row): string => $activityOnly && Row::bool($row, 'hasRealdeals') ? '' : self::chf(Row::int($row, 'servicePriceCents')),
            'forfait_id' => static fn (array $row): string => Row::nullableString($row, 'customerPackageId') ?? '',
        ];
        if (!$activityOnly) {
            $columns['montant_compte_chf'] = static fn (array $row): string => Row::bool($row, 'hasRealdeals') ? '' : self::chf(PackageRules::appointmentRevenueCents(
                Row::int($row, 'servicePriceCents'),
                false,
                $row['recognisedPriceCents'] === null ? null : Row::int($row, 'recognisedPriceCents'),
                Row::nullableString($row, 'customerPackageId') !== null,
            ));
        }
        $columns['duree_minutes'] = static fn (array $row): string => (string) Row::int($row, 'serviceDurationMinutes');
        if (!$activityOnly) {
            $columns += [
                'prenom' => static fn (array $row): string => Row::nullableString($row, 'customerFirstName') ?? '',
                'nom' => static fn (array $row): string => Row::string($row, 'customerLastName'),
                'email' => static fn (array $row): string => Row::nullableString($row, 'customerEmail') ?? '',
                'telephone' => static fn (array $row): string => Row::nullableString($row, 'customerPhone') ?? '',
                'commentaire' => static fn (array $row): string => Row::nullableString($row, 'comment') ?? '',
                'cree_le' => static fn (array $row): string => self::local(Row::string($row, 'createdAt')),
            ];
        }
        $columns['bon_realdeals'] = static fn (array $row): string => Row::bool($row, 'hasRealdeals') ? 'Oui' : '';

        return self::csv($columns, $rows);
    }

    public static function customersCsv(PDO $pdo): string
    {
        return self::csv([
            'id' => static fn (array $row): string => Row::string($row, 'id'),
            'prenom' => static fn (array $row): string => Row::nullableString($row, 'firstName') ?? '',
            'nom' => static fn (array $row): string => Row::string($row, 'lastName'),
            'email' => static fn (array $row): string => Row::string($row, 'email'),
            'telephone' => static fn (array $row): string => Row::string($row, 'phone'),
            'preferences' => static fn (array $row): string => Row::nullableString($row, 'preferences') ?? '',
            'note_interne' => static fn (array $row): string => Row::nullableString($row, 'internalNote') ?? '',
            'premiere_activite' => static fn (array $row): string => self::local(Row::string($row, 'firstSeenAt')),
            'derniere_activite' => static fn (array $row): string => self::local(Row::string($row, 'lastSeenAt')),
            'anonymisee_le' => static fn (array $row): string => self::local(Row::nullableString($row, 'anonymizedAt')),
            'nombre_rendez_vous' => static fn (array $row): string => (string) Row::int($row, 'appointmentCount'),
        ], Sql::rows($pdo, 'SELECT c.*, (SELECT COUNT(*) FROM appointment a WHERE a.customerId = c.id) AS appointmentCount FROM customer c ORDER BY c.lastName, c.firstName, c.id LIMIT ' . self::EXPORT_ROW_LIMIT));
    }

    public static function catalogCsv(PDO $pdo): string
    {
        $bool = static fn (mixed $value): string => $value === null ? '' : ((bool) $value ? 'true' : 'false');

        return self::csv([
            'categorie' => static fn (array $row): string => Row::nullableString($row, 'categoryName') ?? '',
            'categorie_slug' => static fn (array $row): string => Row::nullableString($row, 'categorySlug') ?? '',
            'categorie_active' => static fn (array $row): string => $bool($row['categoryActive']),
            'categorie_ordre' => static fn (array $row): string => $row['categoryOrder'] === null ? '' : (string) Row::int($row, 'categoryOrder'),
            'prestation' => static fn (array $row): string => Row::string($row, 'name'),
            'slug' => static fn (array $row): string => Row::string($row, 'slug'),
            'prix_chf' => static fn (array $row): string => self::chf(Row::int($row, 'priceCents')),
            'duree_minutes' => static fn (array $row): string => (string) Row::int($row, 'durationMinutes'),
            'preparation_minutes' => static fn (array $row): string => (string) Row::int($row, 'preparationMinutes'),
            'rangement_minutes' => static fn (array $row): string => (string) Row::int($row, 'cleanupMinutes'),
            'reservable' => static fn (array $row): string => $bool($row['isBookable']),
            'visible' => static fn (array $row): string => $bool($row['isVisible']),
            'archivee' => static fn (array $row): string => $bool($row['isArchived']),
            'ordre' => static fn (array $row): string => (string) Row::int($row, 'sortOrder'),
        ], Sql::rows($pdo, 'SELECT s.*, c.name AS categoryName, c.slug AS categorySlug, c.isActive AS categoryActive, c.sortOrder AS categoryOrder
            FROM service s LEFT JOIN service_category c ON c.id = s.categoryId
            ORDER BY c.sortOrder IS NULL, c.sortOrder, s.sortOrder, s.name LIMIT ' . self::EXPORT_ROW_LIMIT));
    }

    public static function packagesCsv(PDO $pdo): string
    {
        return self::csv([
            'id' => static fn (array $row): string => Row::string($row, 'id'),
            'client_id' => static fn (array $row): string => Row::string($row, 'customerId'),
            'client' => static fn (array $row): string => trim((Row::nullableString($row, 'firstName') ?? '') . ' ' . Row::string($row, 'lastName')),
            'forfait' => static fn (array $row): string => Row::string($row, 'packageNameSnapshot'),
            'prix_chf' => static fn (array $row): string => self::chf(Row::int($row, 'packagePriceCents')),
            'paiements' => static fn (array $row): string => (string) Row::int($row, 'installmentCount'),
            'seances' => static fn (array $row): string => (string) Row::int($row, 'sessionCountSnapshot'),
            'seances_comptees' => static fn (array $row): string => (string) Row::int($row, 'countedSessions'),
            'validite_debut' => static fn (array $row): string => self::local(Row::nullableString($row, 'validityStartsAt')),
            'validite_exceptionnelle' => static fn (array $row): string => self::local(Row::nullableString($row, 'expiresAtOverride')),
            'validite_fin' => static function (array $row): string {
                $start = Row::nullableString($row, 'validityStartsAt');
                $override = Row::nullableString($row, 'expiresAtOverride');
                $expiry = PackageRules::expiry(
                    $start === null ? null : LocalTime::fromDatabase($start),
                    Row::int($row, 'validityMonthsSnapshot'),
                    $override === null ? null : LocalTime::fromDatabase($override),
                );

                return $expiry === null ? '' : self::local(LocalTime::toDatabase($expiry));
            },
            'statut' => static fn (array $row): string => Row::string($row, 'status'),
            'cree_le' => static fn (array $row): string => self::local(Row::string($row, 'createdAt')),
        ], Sql::rows($pdo, "SELECT cp.*, c.firstName, c.lastName,
              (SELECT COUNT(*) FROM package_session ps WHERE ps.customerPackageId = cp.id AND ps.creditState <> 'RETURNED') AS countedSessions
            FROM customer_package cp JOIN customer c ON c.id = cp.customerId ORDER BY cp.createdAt LIMIT " . self::EXPORT_ROW_LIMIT));
    }

    public static function packageSessionsCsv(PDO $pdo): string
    {
        return self::csv([
            'forfait_id' => static fn (array $row): string => Row::string($row, 'customerPackageId'),
            'forfait' => static fn (array $row): string => Row::string($row, 'packageNameSnapshot'),
            'rendez_vous_id' => static fn (array $row): string => Row::string($row, 'appointmentId'),
            'prestation' => static fn (array $row): string => Row::string($row, 'serviceNameSnapshot'),
            'debut' => static fn (array $row): string => self::local(Row::string($row, 'startsAt')),
            'statut_rendez_vous' => static fn (array $row): string => Row::string($row, 'status'),
            'decision_credit' => static fn (array $row): string => Row::string($row, 'creditState'),
        ], Sql::rows($pdo, 'SELECT ps.customerPackageId, cp.packageNameSnapshot, ps.appointmentId, a.serviceNameSnapshot, a.startsAt, a.status, ps.creditState
            FROM package_session ps JOIN customer_package cp ON cp.id = ps.customerPackageId JOIN appointment a ON a.id = ps.appointmentId
            ORDER BY a.startsAt LIMIT ' . self::EXPORT_ROW_LIMIT));
    }

    public static function anonymizationConfirmation(int $appointmentCount): string
    {
        return "ANONYMISER {$appointmentCount} RENDEZ-VOUS";
    }

    /** @return array{customerId: string, displayName: string, appointmentCount: int, activityCount: int, confirmation: string}|null */
    public static function anonymizationPreview(PDO $pdo, string $emailNormalized): ?array
    {
        $customer = Sql::rows($pdo, 'SELECT id, firstName, lastName, (SELECT COUNT(*) FROM appointment a WHERE a.customerId = c.id) AS appointmentCount
            FROM customer c WHERE emailNormalized = ? AND anonymizedAt IS NULL', [$emailNormalized])[0] ?? null;
        if ($customer === null) {
            return null;
        }
        $id = Row::string($customer, 'id');
        $count = Row::int($customer, 'appointmentCount');

        return [
            'customerId' => $id,
            'displayName' => trim(implode(' ', array_filter([Row::nullableString($customer, 'firstName'), Row::string($customer, 'lastName')]))),
            'appointmentCount' => $count,
            'activityCount' => Sql::int($pdo, 'SELECT COUNT(*) FROM appointment_activity aa JOIN appointment a ON a.id = aa.appointmentId WHERE a.customerId = ?', [$id]),
            'confirmation' => self::anonymizationConfirmation($count),
        ];
    }

    /**
     * Efface les coordonnées d'une personne, de ses rendez-vous, de leur
     * activité et des e-mails envoyés. L'adresse de remplacement reste unique ; son changement fait
     * incrémenter `identityVersion` par le trigger : la session ouverte de la
     * personne cesse aussitôt d'être valide.
     *
     * @return array{appointmentCount: int, activityCount: int}
     */
    public static function anonymize(PDO $pdo, string $customerId, string $confirmation): array
    {
        return Transaction::run($pdo, static function (PDO $pdo) use ($customerId, $confirmation): array {
            $customer = Sql::rows($pdo, 'SELECT id, emailNormalized, anonymizedAt FROM customer WHERE id = ? FOR UPDATE', [$customerId])[0] ?? null;
            if ($customer === null || Row::nullableString($customer, 'anonymizedAt') !== null) {
                throw new AdminException('customer-unavailable');
            }
            $count = Sql::int($pdo, 'SELECT COUNT(*) FROM appointment WHERE customerId = ?', [$customerId]);
            if ($confirmation !== self::anonymizationConfirmation($count)) {
                throw new AdminException('invalid-confirmation');
            }
            // Avant de vider les rendez-vous : eux et leurs adresses retrouvent les
            // anciens e-mails restés sans client. Un échec n'a plus d'adresse où
            // repartir : il cesse d'alerter.
            Sql::run($pdo, "UPDATE email_delivery SET recipient = 'Coordonnées effacées', error = NULL, payload = NULL,
                deduplicationKey = IF(status = 'PENDING', NULL, deduplicationKey), status = IF(status IN ('PENDING', 'FAILED'), 'SKIPPED', status)
                WHERE customerId = ? OR (customerId IS NULL AND kind NOT IN (" . AdminEmails::INSTITUTE_KINDS . ")
                    AND (recipient = ? OR recipient IN (SELECT customerEmail FROM appointment WHERE customerId = ?)
                        OR appointmentId IN (SELECT id FROM appointment WHERE customerId = ?)))",
                [$customerId, Row::string($customer, 'emailNormalized'), $customerId, $customerId]);
            Sql::run($pdo, 'DELETE FROM login_code WHERE customerId = ?', [$customerId]);
            $placeholder = "anonymized-{$customerId}";
            $activities = Sql::run($pdo, "UPDATE appointment_activity aa JOIN appointment a ON a.id = aa.appointmentId
                SET aa.customerFirstNameSnapshot = NULL, aa.customerLastNameSnapshot = 'Coordonnées effacées' WHERE a.customerId = ?", [$customerId])->rowCount();
            $appointments = Sql::run($pdo, "UPDATE appointment SET customerFirstName = NULL, customerLastName = 'Coordonnées effacées',
                customerSearchName = 'coordonnees effacees', customerEmail = NULL, customerPhone = NULL, comment = NULL WHERE customerId = ?", [$customerId])->rowCount();
            Sql::run($pdo, "UPDATE customer SET firstName = NULL, lastName = 'Coordonnées effacées', email = ?, emailNormalized = ?, phone = ?, phoneNormalized = ?,
                searchName = 'coordonnees effacees', internalNote = NULL, preferences = NULL, anonymizedAt = UTC_TIMESTAMP(3) WHERE id = ?",
                ["{$placeholder}@invalid.local", "{$placeholder}@invalid.local", $placeholder, $placeholder, $customerId]);
            Audit::write($pdo, 'ADMIN', 'admin', 'CUSTOMER', $customerId, 'ANONYMIZED', null, ['appointmentCount' => $appointments, 'activityCount' => $activities], ['anonymized' => true]);

            return ['appointmentCount' => $appointments, 'activityCount' => $activities];
        });
    }

    /**
     * @param array<string, callable(array<string, mixed>): string> $columns
     * @param list<array<string, mixed>> $rows
     */
    private static function csv(array $columns, array $rows): string
    {
        $lines = [implode(';', array_map(self::cell(...), array_keys($columns)))];
        foreach ($rows as $row) {
            $lines[] = implode(';', array_map(static fn (callable $value): string => self::cell($value($row)), $columns));
        }

        return "\u{FEFF}" . implode("\r\n", $lines) . "\r\n";
    }

    private static function cell(string $value): string
    {
        $safe = preg_match('/^[=+\-@]/', $value) === 1 ? "'{$value}" : $value;

        return '"' . str_replace('"', '""', $safe) . '"';
    }

    private static function chf(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    /** `2026-08-10 08:00`, heure suisse. */
    private static function local(?string $databaseValue): string
    {
        return $databaseValue === null ? '' : LocalTime::fromDatabase($databaseValue)->setTimezone(LocalTime::zone())->format('Y-m-d H:i');
    }
}
