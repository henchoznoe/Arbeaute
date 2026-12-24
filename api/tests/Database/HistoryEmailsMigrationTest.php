<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Database;

use Arbeaute\Database\Row;
use Arbeaute\Database\Sql;

/** La reprise des anciens e-mails : reliés à leur client seulement quand l'adresse le prouve. */
final class HistoryEmailsMigrationTest extends DatabaseTestCase
{
    public function testLinksOldEmailsOnlyWhenTheAddressProvesTheCustomer(): void
    {
        $this->bookableInstitute();
        $this->customer('cus', 'lea@example.ch');
        $this->customer('autre', 'zoe@example.ch');
        $this->appointment('rdv', '2026-08-10 06:00:00.000', '2026-08-10 06:30:00.000', ['customerId' => 'cus', 'customerEmail' => 'lea@example.ch']);
        // La fiche a changé d'adresse depuis : le rendez-vous passé garde l'ancienne.
        $this->appointment('ancien', '2026-08-11 06:00:00.000', '2026-08-11 06:30:00.000', ['customerId' => 'cus', 'customerEmail' => 'ancienne@example.ch']);
        $this->appointment('repris', '2026-08-12 06:00:00.000', '2026-08-12 06:30:00.000', ['customerId' => 'autre', 'customerEmail' => 'zoe@example.ch']);
        $expected = [];
        foreach ([
            ['a', 'BOOKING_CONFIRMATION', 'lea@example.ch', 'rdv', 'cus'],
            ['b', 'BOOKING_CONFIRMATION', 'ancienne@example.ch', 'ancien', 'cus'],
            ['c', 'BOOKING_CONFIRMATION', 'inconnue@example.ch', 'repris', null],
            ['d', 'LATE_REQUEST_DECLINED', 'lea@example.ch', null, 'cus'],
            ['e', 'LATE_REQUEST_SUBMITTED', 'lea@example.ch', null, null],
            ['f', 'WEEKLY_DIGEST', 'lea@example.ch', null, null],
        ] as [$id, $kind, $recipient, $appointmentId, $customerId]) {
            $this->insert('email_delivery', ['id' => $id, 'kind' => $kind, 'status' => 'SENT', 'recipient' => $recipient, 'subject' => 'x', 'appointmentId' => $appointmentId, 'updatedAt' => '2026-08-01 10:00:00.000']);
            $expected[$id] = [$customerId, '2026-08-01 10:00:00.000'];
        }

        $migration = (string) file_get_contents(dirname(__DIR__, 2) . '/migrations/0005_history_emails.sql');
        self::assertSame(2, preg_match_all('/^UPDATE .*?;/ms', $migration, $updates));
        foreach ($updates[0] as $update) {
            $this->pdo->exec($update);
        }

        $links = [];
        foreach (Sql::rows($this->pdo, 'SELECT id, customerId, updatedAt FROM email_delivery ORDER BY id') as $row) {
            $links[Row::string($row, 'id')] = [$row['customerId'], $row['updatedAt']];
        }
        self::assertSame($expected, $links);
    }
}
