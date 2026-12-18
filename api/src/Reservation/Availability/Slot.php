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
    ) {
    }

    /** @return array{startsAt: string, label: string, state: 'OPEN'|'ON_REQUEST'} */
    public function jsonSerialize(): array
    {
        return ['startsAt' => $this->startsAt, 'label' => $this->label, 'state' => $this->onRequest ? 'ON_REQUEST' : 'OPEN'];
    }
}
