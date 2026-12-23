<?php

declare(strict_types=1);

namespace Arbeaute\Reservation;

use Arbeaute\Database\Sql;
use Arbeaute\Packages\Milestones;
use DateTimeImmutable;
use PDO;

/** L'écriture d'un déplacement. L'appelant tient le verrou et a vérifié le créneau. */
final class VisitMover
{
    /**
     * Les soins se suivent à partir de l'heure d'arrivée, avec leurs durées
     * enregistrées. Un soin annulé quitte la visite : rétabli plus tard, il
     * reprend son ancienne heure, seul.
     *
     * @param non-empty-list<Appointment> $members par heure
     * @return non-empty-list<Appointment> avec `previousStartsAt`
     */
    public static function apply(PDO $pdo, array $members, DateTimeImmutable $startsAt): array
    {
        $offsets = Visit::offsets(array_map(static fn (Appointment $member) => $member->timingsFromSnapshot(), $members));
        $moves = [];
        foreach ($members as $index => $member) {
            $moves[] = ['from' => $member->startsAt, 'to' => $startsAt->modify("+{$offsets[$index]} minutes")];
        }
        foreach (Visit::writeOrder($moves) as $index) {
            $member = $members[$index];
            $bounds = AppointmentWriter::bounds($moves[$index]['to'], $member->durationMinutes, $member->preparationMinutes, $member->cleanupMinutes);
            Sql::run($pdo, 'UPDATE appointment SET startsAt = ?, endsAt = ?, occupiedStartsAt = ?, occupiedEndsAt = ? WHERE id = ?', [...array_values($bounds), $member->id]);
        }
        if ($members[0]->visitId !== null) {
            Sql::run($pdo, "UPDATE appointment SET visitId = NULL WHERE visitId = ? AND status <> 'CONFIRMED'", [$members[0]->visitId]);
        }

        return array_map(static function (Appointment $member) use ($pdo): Appointment {
            Milestones::syncForAppointment($pdo, $member->id);

            return (Appointment::find($pdo, $member->id) ?? throw new \LogicException('Rendez-vous introuvable.'))->withPreviousStartsAt($member->startsAt);
        }, $members);
    }
}
