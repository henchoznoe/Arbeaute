<?php

declare(strict_types=1);

namespace Arbeaute\Catalog;

use Arbeaute\Admin\AdminException;
use Arbeaute\Audit\Audit;
use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;
use Arbeaute\Database\Transaction;
use Arbeaute\Support\Id;
use PDO;
use PDOException;

/**
 * Port de `lib/actions/catalog.ts` : les groupes et les prestations.
 *
 * Chaque écriture pose une demande de publication dans sa transaction : les
 * pages publiques sont prérendues depuis ce catalogue.
 */
final class AdminCatalog
{
    /** Les colonnes qu'enregistre le formulaire d'une prestation. */
    public const array SERVICE_COLUMNS = [
        'categoryId', 'name', 'description',
        'durationMinutes', 'priceCents', 'priceNote', 'realdealsValidUntil',
        'color', 'isBookable', 'isVisible', 'imageDisplayMode',
    ];
    private const array AUDITED = ['name', 'categoryId', 'priceCents', 'durationMinutes', 'isBookable', 'isVisible', 'realdealsValidUntil'];

    /**
     * Les groupes, chacun avec toutes ses prestations, y compris celles mises de côté.
     *
     * @return list<array<string, mixed>>
     */
    public static function overview(PDO $pdo): array
    {
        $categories = Sql::rows($pdo, 'SELECT id, name, description, color, isActive FROM service_category ORDER BY sortOrder, name');
        $services = Sql::rows($pdo, 'SELECT id, categoryId, name, durationMinutes, priceCents, color, isVisible, isBookable, isArchived FROM service ORDER BY sortOrder, name');

        return array_map(static fn (array $category): array => [
            'id' => Row::string($category, 'id'),
            'name' => Row::string($category, 'name'),
            'description' => Row::nullableString($category, 'description'),
            'color' => Row::string($category, 'color'),
            'isActive' => Row::bool($category, 'isActive'),
            'services' => array_values(array_map(static fn (array $service): array => [
                'id' => Row::string($service, 'id'),
                'name' => Row::string($service, 'name'),
                'durationMinutes' => Row::int($service, 'durationMinutes'),
                'priceCents' => Row::int($service, 'priceCents'),
                'color' => Row::string($service, 'color'),
                'isVisible' => Row::bool($service, 'isVisible'),
                'isBookable' => Row::bool($service, 'isBookable'),
                'isArchived' => Row::bool($service, 'isArchived'),
            ], array_filter($services, static fn (array $service): bool => Row::nullableString($service, 'categoryId') === Row::string($category, 'id')))),
        ], $categories);
    }

    /** @return list<array{id: string, name: string}> */
    public static function categoryOptions(PDO $pdo, bool $activeOnly): array
    {
        return array_map(
            static fn (array $row): array => ['id' => Row::string($row, 'id'), 'name' => Row::string($row, 'name')],
            Sql::rows($pdo, 'SELECT id, name FROM service_category' . ($activeOnly ? ' WHERE isActive = 1' : '') . ' ORDER BY sortOrder, name'),
        );
    }

    /** @return array<string, mixed>|null */
    public static function service(PDO $pdo, string $id): ?array
    {
        $row = Sql::rows($pdo, 'SELECT id, slug, ' . implode(', ', self::SERVICE_COLUMNS) . ', imageUrl, consentFormUrl, isArchived FROM service WHERE id = ?', [$id])[0] ?? null;
        if ($row === null) {
            return null;
        }
        foreach (['durationMinutes', 'priceCents'] as $column) {
            $row[$column] = Row::int($row, $column);
        }
        foreach (['isBookable', 'isVisible', 'isArchived'] as $column) {
            $row[$column] = Row::bool($row, $column);
        }

        return $row;
    }

    /** @param array{name: string, description: ?string, color: string} $values */
    public static function saveCategory(PDO $pdo, ?string $id, array $values): string
    {
        return Transaction::run($pdo, static function (PDO $pdo) use ($id, $values): string {
            if ($id === null) {
                $id = Id::generate();
                $slug = self::uniqueSlug($pdo, 'service_category', $values['name'], 'groupe');
                $order = Sql::int($pdo, 'SELECT COALESCE(MAX(sortOrder), -1) + 1 FROM service_category');
                Sql::run($pdo, 'INSERT INTO service_category (id, slug, name, description, color, sortOrder) VALUES (?, ?, ?, ?, ?, ?)', [$id, $slug, $values['name'], $values['description'], $values['color'], $order]);
                Audit::write($pdo, 'ADMIN', 'admin', 'SERVICE_CATEGORY', $id, 'CREATED', $values['name'], after: ['name' => $values['name'], 'color' => $values['color']]);
            } else {
                $before = Sql::rows($pdo, 'SELECT name, color FROM service_category WHERE id = ? FOR UPDATE', [$id])[0] ?? throw new AdminException(AdminException::NOT_FOUND);
                Sql::run($pdo, 'UPDATE service_category SET name = ?, description = ?, color = ? WHERE id = ?', [$values['name'], $values['description'], $values['color'], $id]);
                Audit::write($pdo, 'ADMIN', 'admin', 'SERVICE_CATEGORY', $id, 'UPDATED', $values['name'], ['name' => Row::string($before, 'name'), 'color' => Row::string($before, 'color')], ['name' => $values['name'], 'color' => $values['color']]);
            }
            Publication::request($pdo);

            return $id;
        });
    }

    public static function toggleCategory(PDO $pdo, string $id): void
    {
        Transaction::run($pdo, static function (PDO $pdo) use ($id): void {
            $row = Sql::rows($pdo, 'SELECT name, isActive FROM service_category WHERE id = ? FOR UPDATE', [$id])[0] ?? throw new AdminException(AdminException::NOT_FOUND);
            $active = !Row::bool($row, 'isActive');
            Sql::run($pdo, 'UPDATE service_category SET isActive = ? WHERE id = ?', [$active ? 1 : 0, $id]);
            Audit::write($pdo, 'ADMIN', 'admin', 'SERVICE_CATEGORY', $id, $active ? 'RESTORED' : 'ARCHIVED', Row::string($row, 'name'), ['isActive' => !$active], ['isActive' => $active]);
            Publication::request($pdo);
        });
    }

    public static function moveCategory(PDO $pdo, string $id, string $direction): void
    {
        self::move($pdo, 'service_category', 'SERVICE_CATEGORY', null, $id, $direction);
    }

    /** @param array<string, scalar|null> $values colonnes de `SERVICE_COLUMNS` */
    public static function saveService(PDO $pdo, ?string $id, array $values): string
    {
        $columns = self::SERVICE_COLUMNS;
        try {
            return Transaction::run($pdo, static function (PDO $pdo) use ($id, $values, $columns): string {
                $ordered = array_map(static fn (string $column): bool|float|int|string|null => $values[$column] ?? null, $columns);
                if ($id === null) {
                    $id = Id::generate();
                    $slug = self::serviceSlug($pdo, $values);
                    $order = Sql::int($pdo, 'SELECT COALESCE(MAX(sortOrder), -1) + 1 FROM service WHERE categoryId <=> ?', [$values['categoryId'] ?? null]);
                    Sql::run(
                        $pdo,
                        'INSERT INTO service (id, slug, sortOrder, ' . implode(', ', $columns) . ') VALUES (?, ?, ?' . str_repeat(', ?', count($columns)) . ')',
                        [$id, $slug, $order, ...$ordered],
                    );
                    Audit::write($pdo, 'ADMIN', 'admin', 'SERVICE', $id, 'CREATED', (string) $values['name'], after: self::audited($values));
                } else {
                    $before = Sql::rows($pdo, 'SELECT slug, ' . implode(', ', self::AUDITED) . ' FROM service WHERE id = ? FOR UPDATE', [$id])[0] ?? throw new AdminException(AdminException::NOT_FOUND);
                    // Une copie qui reçoit son vrai nom en prend aussi l'adresse ; les
                    // autres gardent la leur, que Google connaît.
                    if (preg_match('/(^|-)copie(-\d+)?$/', Row::string($before, 'slug')) === 1 && Row::string($before, 'name') !== $values['name']) {
                        Sql::run($pdo, 'UPDATE service SET slug = ? WHERE id = ?', [self::serviceSlug($pdo, $values, $id), $id]);
                    }
                    Sql::run(
                        $pdo,
                        'UPDATE service SET ' . implode(', ', array_map(static fn (string $column): string => "{$column} = ?", $columns)) . ' WHERE id = ?',
                        [...$ordered, $id],
                    );
                    Audit::write($pdo, 'ADMIN', 'admin', 'SERVICE', $id, 'UPDATED', (string) $values['name'], self::audited($before), self::audited($values));
                }
                Publication::request($pdo);

                return $id;
            });
        } catch (PDOException $exception) {
            // Groupe inconnu : la clé étrangère refuse l'écriture.
            if (($exception->errorInfo[1] ?? null) === 1452) {
                throw new AdminException('invalid');
            }
            throw $exception;
        }
    }

    /** Copie mise en service, avec la même photo : supprimer l'une ne touche pas l'autre. */
    public static function duplicateService(PDO $pdo, string $id): string
    {
        return Transaction::run($pdo, static function (PDO $pdo) use ($id): string {
            $source = Sql::rows($pdo, 'SELECT * FROM service WHERE id = ?', [$id])[0] ?? throw new AdminException(AdminException::NOT_FOUND);
            $name = Row::string($source, 'name') . ' — copie';
            $copy = $source;
            unset($copy['id'], $copy['agendaSourceId'], $copy['createdAt'], $copy['updatedAt']);
            $copy['name'] = $name;
            $copy['slug'] = self::uniqueSlug($pdo, 'service', $name, 'prestation');
            $copy['isArchived'] = 0;
            $newId = Id::generate();
            $columns = ['id', ...array_keys($copy)];
            Sql::run(
                $pdo,
                'INSERT INTO service (' . implode(', ', $columns) . ') VALUES (?' . str_repeat(', ?', count($copy)) . ')',
                [$newId, ...array_map(static fn (mixed $value): bool|float|int|string|null => is_scalar($value) || $value === null ? $value : null, array_values($copy))],
            );
            Audit::write($pdo, 'ADMIN', 'admin', 'SERVICE', $newId, 'CREATED', $name, after: ['duplicatedFrom' => $id, 'name' => $name]);
            Publication::request($pdo);

            return $newId;
        });
    }

    public static function toggleServiceArchive(PDO $pdo, string $id): void
    {
        Transaction::run($pdo, static function (PDO $pdo) use ($id): void {
            $row = Sql::rows($pdo, 'SELECT name, isArchived FROM service WHERE id = ? FOR UPDATE', [$id])[0] ?? throw new AdminException(AdminException::NOT_FOUND);
            $archived = !Row::bool($row, 'isArchived');
            Sql::run($pdo, 'UPDATE service SET isArchived = ? WHERE id = ?', [$archived ? 1 : 0, $id]);
            Audit::write($pdo, 'ADMIN', 'admin', 'SERVICE', $id, $archived ? 'ARCHIVED' : 'RESTORED', Row::string($row, 'name'), ['isArchived' => !$archived], ['isArchived' => $archived]);
            Publication::request($pdo);
        });
    }

    public static function moveService(PDO $pdo, string $id, string $direction): void
    {
        $row = Sql::rows($pdo, 'SELECT categoryId FROM service WHERE id = ?', [$id])[0] ?? throw new AdminException(AdminException::NOT_FOUND);
        self::move($pdo, 'service', 'SERVICE', Row::nullableString($row, 'categoryId'), $id, $direction);
    }

    /**
     * Supprime une prestation jamais réservée. Renvoie ses fichiers, à effacer
     * après coup s'ils ne servent plus ailleurs.
     *
     * @return list<string>
     */
    public static function deleteService(PDO $pdo, string $id): array
    {
        try {
            return Transaction::run($pdo, static function (PDO $pdo) use ($id): array {
                $row = Sql::rows($pdo, 'SELECT name, imageUrl, consentFormUrl FROM service WHERE id = ? FOR UPDATE', [$id])[0] ?? throw new AdminException(AdminException::NOT_FOUND);
                Sql::run($pdo, 'DELETE FROM service WHERE id = ?', [$id]);
                Audit::write($pdo, 'ADMIN', 'admin', 'SERVICE', $id, 'DELETED', Row::string($row, 'name'), ['name' => Row::string($row, 'name'), 'hadImage' => Row::nullableString($row, 'imageUrl') !== null]);
                Publication::request($pdo);

                return array_values(array_filter([Row::nullableString($row, 'imageUrl'), Row::nullableString($row, 'consentFormUrl')]));
            });
        } catch (PDOException $exception) {
            // Rendez-vous, demande ou forfait qui la nomme : la clé étrangère refuse.
            if (($exception->errorInfo[1] ?? null) === 1451) {
                throw new AdminException('in-use');
            }
            throw $exception;
        }
    }

    /**
     * Pose ou retire la photo (`imageUrl`) ou le formulaire (`consentFormUrl`)
     * d'une prestation. Renvoie l'ancien fichier.
     */
    public static function setServiceFile(PDO $pdo, string $id, string $column, ?string $url): ?string
    {
        if (!in_array($column, ['imageUrl', 'consentFormUrl'], true)) {
            throw new AdminException('invalid');
        }
        $flag = $column === 'imageUrl' ? 'Image' : 'ConsentForm';

        return Transaction::run($pdo, static function (PDO $pdo) use ($id, $column, $url, $flag): ?string {
            $row = Sql::rows($pdo, "SELECT name, {$column} AS file FROM service WHERE id = ? FOR UPDATE", [$id])[0] ?? throw new AdminException(AdminException::NOT_FOUND);
            $previous = Row::nullableString($row, 'file');
            Sql::run($pdo, "UPDATE service SET {$column} = ? WHERE id = ?", [$url, $id]);
            Audit::write($pdo, 'ADMIN', 'admin', 'SERVICE', $id, $url === null ? 'FILE_REMOVED' : 'FILE_ASSIGNED', Row::string($row, 'name'), ["had{$flag}" => $previous !== null], ["has{$flag}" => $url !== null]);
            Publication::request($pdo);

            return $previous;
        });
    }

    /** Un fichier encore nommé par une prestation ou un forfait ne s'efface pas. */
    public static function isReferenced(PDO $pdo, string $url): bool
    {
        return Sql::int($pdo, 'SELECT (SELECT COUNT(*) FROM service WHERE imageUrl = ? OR consentFormUrl = ?) + (SELECT COUNT(*) FROM package WHERE imageUrl = ?)', [$url, $url, $url]) > 0;
    }

    /**
     * Échange une ligne avec sa voisine. L'ordre est d'abord renuméroté : deux
     * rangs égaux (import, ajout simultané) rendraient l'échange sans effet.
     */
    public static function move(PDO $pdo, string $table, string $entityType, ?string $categoryId, string $id, string $direction): void
    {
        if (!in_array($direction, ['up', 'down'], true)) {
            throw new AdminException('invalid');
        }
        Transaction::run($pdo, static function (PDO $pdo) use ($table, $entityType, $categoryId, $id, $direction): void {
            $scope = $table === 'service' ? ' WHERE categoryId <=> ?' : '';
            $ids = array_map(static fn (array $row): string => Row::string($row, 'id'), Sql::rows($pdo, "SELECT id FROM {$table}{$scope} ORDER BY sortOrder, name FOR UPDATE", $scope === '' ? [] : [$categoryId]));
            $index = array_search($id, $ids, true);
            if ($index === false) {
                throw new AdminException(AdminException::NOT_FOUND);
            }
            $swap = $direction === 'up' ? $index - 1 : $index + 1;
            if ($swap < 0 || $swap >= count($ids)) {
                return;
            }
            [$ids[$index], $ids[$swap]] = [$ids[$swap], $ids[$index]];
            foreach ($ids as $order => $rowId) {
                Sql::run($pdo, "UPDATE {$table} SET sortOrder = ? WHERE id = ?", [$order, $rowId]);
            }
            Audit::write($pdo, 'ADMIN', 'admin', $entityType, $id, 'REORDERED', null, ['sortOrder' => $index], ['sortOrder' => $swap]);
            Publication::request($pdo);
        });
    }

    /**
     * « Épilation laser » + « Nuque » → `epilation-laser-nuque` : « Visage »
     * seul existe dans plusieurs groupes.
     *
     * @param array<string, scalar|null> $values
     */
    private static function serviceSlug(PDO $pdo, array $values, ?string $excludeId = null): string
    {
        $name = (string) $values['name'];
        $category = Sql::rows($pdo, 'SELECT name FROM service_category WHERE id = ?', [$values['categoryId'] ?? null])[0]['name'] ?? '';

        return self::uniqueSlug($pdo, 'service', is_string($category) && mb_stripos($name, $category) === false ? "{$category} {$name}" : $name, 'prestation', $excludeId);
    }

    public static function uniqueSlug(PDO $pdo, string $table, string $name, string $fallback, ?string $excludeId = null): string
    {
        $decomposed = \Normalizer::normalize($name, \Normalizer::FORM_D);
        $ascii = preg_replace('/\p{Mn}+/u', '', is_string($decomposed) ? $decomposed : $name) ?? '';
        $base = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($ascii)) ?? '', '-');
        $base = $base === '' ? $fallback : $base;
        $slug = $base;
        // Un soin et une famille partagent `/prestations/…` : jamais la même adresse.
        $other = match ($table) {
            'service' => 'service_category',
            'service_category' => 'service',
            default => null,
        };
        $taken = static fn (string $slug): bool => Sql::int($pdo, "SELECT COUNT(*) FROM {$table} WHERE slug = ? AND id <> ?", [$slug, $excludeId ?? '']) > 0
            || ($other !== null && Sql::int($pdo, "SELECT COUNT(*) FROM {$other} WHERE slug = ?", [$slug]) > 0);
        for ($suffix = 2; $taken($slug); $suffix++) {
            $slug = "{$base}-{$suffix}";
        }

        return $slug;
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, scalar|null>
     */
    private static function audited(array $values): array
    {
        $audited = [];
        foreach (self::AUDITED as $column) {
            $value = $values[$column] ?? null;
            $audited[$column] = match (true) {
                in_array($column, ['isBookable', 'isVisible'], true) => (bool) $value,
                is_scalar($value) || $value === null => $value,
                default => null,
            };
        }

        return $audited;
    }
}
