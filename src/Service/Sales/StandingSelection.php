<?php

declare(strict_types=1);

namespace App\Service\Sales;

use App\Entity\Zone;
use App\Exception\InvalidSelectionException;

/** A number of places at one tariff in a standing zone. */
final readonly class StandingSelection
{
    public function __construct(
        public Zone $zone,
        public string $tariffCode,
        public int $quantity,
    ) {
        if (!$zone->isStanding()) {
            throw new InvalidSelectionException(\sprintf('La zone « %s » est assise : choisissez des places sur le plan.', $zone->getName()));
        }
        if ($quantity < 1) {
            throw new InvalidSelectionException('La quantité doit être d\'au moins 1.');
        }
    }
}
