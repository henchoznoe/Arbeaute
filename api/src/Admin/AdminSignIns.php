<?php

declare(strict_types=1);

namespace Arbeaute\Admin;

use Arbeaute\Database\Sql;
use Arbeaute\Reservation\LocalTime;
use Arbeaute\Support\Id;
use DateTimeImmutable;
use PDO;

/** Qui s'est connecté à l'administration, quand et depuis quel appareil. */
final class AdminSignIns
{
    public const string SIGNED_IN = 'SIGNED_IN';
    public const string SIGNED_OUT = 'SIGNED_OUT';
    public const string FAILED = 'FAILED';
    private const int KEEP_DAYS = 90;

    /** Du plus précis au plus vague : un iPhone s'annonce aussi « like Mac OS X ». */
    private const array DEVICES = ['iPhone' => 'iPhone', 'iPad' => 'iPad', 'Android' => 'Android', 'Windows' => 'Windows', 'Macintosh' => 'Mac'];

    /** @param self::SIGNED_IN|self::SIGNED_OUT|self::FAILED $outcome */
    public static function record(PDO $pdo, AdminAccount $account, string $outcome, string $userAgent, DateTimeImmutable $now): void
    {
        $device = self::device($userAgent);
        if ($outcome === self::FAILED) {
            $grouped = Sql::run(
                $pdo,
                "UPDATE admin_sign_in SET attempts = attempts + 1, device = ? WHERE account = ? AND outcome = 'FAILED' AND createdAt > ? ORDER BY createdAt DESC LIMIT 1",
                [$device, $account->value, LocalTime::toDatabase($now->modify('-15 minutes'))],
            );
            if ($grouped->rowCount() > 0) {
                return;
            }
        }
        Sql::run(
            $pdo,
            'INSERT INTO admin_sign_in (id, account, outcome, device, createdAt) VALUES (?, ?, ?, ?, ?)',
            [Id::generate(), $account->value, $outcome, $device, LocalTime::toDatabase($now)],
        );
    }

    public static function purge(PDO $pdo, DateTimeImmutable $now): void
    {
        Sql::run($pdo, 'DELETE FROM admin_sign_in WHERE createdAt < ?', [LocalTime::toDatabase($now->modify('-' . self::KEEP_DAYS . ' days'))]);
    }

    private static function device(string $userAgent): ?string
    {
        foreach (self::DEVICES as $mark => $name) {
            if (str_contains($userAgent, $mark)) {
                return $name;
            }
        }

        return null;
    }
}
