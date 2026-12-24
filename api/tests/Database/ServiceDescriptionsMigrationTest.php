<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Database;

use Arbeaute\Database\Migrator;
use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;

/** Les textes des soins remplissent le site sans effacer ce qu'Arzu a écrit depuis. */
final class ServiceDescriptionsMigrationTest extends DatabaseTestCase
{
    public function testFillsOnlyTheDescriptionsNobodyChanged(): void
    {
        $this->service('vide', ['slug' => 'epilation-laser-dos']);
        $this->service('connu', ['slug' => 'soin-visage-bio', 'description' => 'Découvrez notre soin du visage exclusif, utilisant des produits bio pour une expérience naturelle et apaisante.']);
        $this->service('corrige', ['slug' => 'peeling-tca', 'description' => 'Écrit par Arzu.']);
        $this->service('nouveau', ['slug' => 'nouveau-soin']);

        $statements = Migrator::statements((string) file_get_contents(dirname(__DIR__, 2) . '/migrations/0009_service_descriptions.sql'));
        self::assertCount(39, $statements);
        foreach ($statements as $statement) {
            $this->pdo->exec($statement);
        }

        $texts = [];
        foreach (Sql::rows($this->pdo, 'SELECT id, description FROM service') as $row) {
            $texts[Row::string($row, 'id')] = Row::nullableString($row, 'description');
        }
        self::assertStringStartsWith('L’épilation laser du dos', (string) $texts['vide']);
        self::assertStringContainsString("\n\nCombien de séances ?", (string) $texts['vide']);
        self::assertStringStartsWith('Un soin du visage bio', (string) $texts['connu']);
        self::assertSame('Écrit par Arzu.', $texts['corrige']);
        self::assertNull($texts['nouveau']);
        self::assertSame(1, $this->rowCount('site_publication', 'requestedAt IS NOT NULL'));
    }
}
