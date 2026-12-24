<?php

declare(strict_types=1);

namespace Arbeaute\Reservation\Availability;

use JsonSerializable;

/**
 * `onRequest` : l'heure est libre, mais trop proche pour être réservée en
 * ligne. Elle reste affichée au lieu de disparaître — une journée vide qui
 * s'annonce « complète » coûte une réservation à chaque fois.
 */
final readonly class Slot implements JsonSerializable
{
    public function __construct(
        public string $startsAt,
        public string $label,
        public bool $onRequest,
        /** L'heure touche un autre rendez-vous : la choisir ne laisse pas de trou. */
        public bool $suggested = false,
    ) {
    }

    /** @return array{startsAt: string, label: string, state: 'OPEN'|'ON_REQUEST', suggested?: true} */
    public function jsonSerialize(): array
    {
        return ['startsAt' => $this->startsAt, 'label' => $this->label, 'state' => $this->onRequest ? 'ON_REQUEST' : 'OPEN', ...($this->suggested ? ['suggested' => true] : [])];
    }
}
