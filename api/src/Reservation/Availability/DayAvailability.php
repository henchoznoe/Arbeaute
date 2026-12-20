<?php

declare(strict_types=1);

namespace Arbeaute\Reservation\Availability;

use JsonSerializable;

final readonly class DayAvailability implements JsonSerializable
{
    /** @param list<Slot> $slots */
    public function __construct(public DayState $state, public array $slots = [])
    {
    }

    public static function closed(): self
    {
        return new self(DayState::Closed);
    }

    /** @return array{state: string, slots: list<Slot>} */
    public function jsonSerialize(): array
    {
        return ['state' => $this->state->value, 'slots' => $this->slots];
    }
}
