<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Admin;

use Arbeaute\Admin\Conflicts;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/** Port de `tests/admin/conflicts.test.ts`. */
final class ConflictsTest extends TestCase
{
    /** @return array{id: string, startsAt: DateTimeImmutable, endsAt: DateTimeImmutable, occupiedStartsAt: DateTimeImmutable, occupiedEndsAt: DateTimeImmutable, status: string} */
    private static function appointment(string $id, string $start, string $end, int $preparation = 0, int $cleanup = 0, string $status = 'CONFIRMED'): array
    {
        $startsAt = new DateTimeImmutable($start);
        $endsAt = new DateTimeImmutable($end);

        return [
            'id' => $id,
            'startsAt' => $startsAt,
            'endsAt' => $endsAt,
            'occupiedStartsAt' => $startsAt->modify("-{$preparation} minutes"),
            'occupiedEndsAt' => $endsAt->modify("+{$cleanup} minutes"),
            'status' => $status,
        ];
    }

    public function testKeepsDirectLinksInAChainWithoutInventingAnOverlap(): void
    {
        $conflicts = Conflicts::find([
            self::appointment('a', '2026-09-05T08:00Z', '2026-09-05T09:00Z'),
            self::appointment('b', '2026-09-05T08:45Z', '2026-09-05T09:45Z'),
            self::appointment('c', '2026-09-05T09:30Z', '2026-09-05T10:00Z'),
        ]);

        self::assertSame([['a', 'b'], ['b', 'c']], array_map(static fn (array $c): array => [$c['firstId'], $c['secondId']], $conflicts));
        self::assertSame([['b', 'c', 'a']], Conflicts::group($conflicts));
    }

    public function testAllowsAdjacentAppointmentsAndIgnoresInactiveStatuses(): void
    {
        $a = self::appointment('a', '2026-09-05T08:00Z', '2026-09-05T09:00Z');

        self::assertSame([], Conflicts::find([
            $a,
            self::appointment('b', '2026-09-05T09:00Z', '2026-09-05T10:00Z'),
            ['id' => 'cancelled', 'status' => 'CANCELLED'] + $a,
            ['id' => 'done', 'status' => 'COMPLETED'] + $a,
            ['id' => 'absent', 'status' => 'NO_SHOW'] + $a,
        ]));
    }

    public function testTellsBuffersFromCareAndDropsAPastConflict(): void
    {
        $a = self::appointment('a', '2026-09-05T08:00Z', '2026-09-05T09:00Z');
        $b = self::appointment('b', '2026-09-05T09:00Z', '2026-09-05T10:00Z', 15);

        self::assertTrue(Conflicts::find([$a, $b])[0]['buffersOnly']);
        self::assertSame([], Conflicts::find([$a, $b], new DateTimeImmutable('2026-09-05T09:00Z')));
        self::assertCount(1, Conflicts::find([$a, $b], new DateTimeImmutable('2026-09-05T08:50Z')));
    }

    public function testDoesNotConfuseTheTwo0230sWhenClocksGoBack(): void
    {
        self::assertSame([], Conflicts::find([
            self::appointment('a', '2026-10-25T00:15Z', '2026-10-25T00:45Z'),
            self::appointment('b', '2026-10-25T01:15Z', '2026-10-25T01:45Z'),
        ]));
    }
}
