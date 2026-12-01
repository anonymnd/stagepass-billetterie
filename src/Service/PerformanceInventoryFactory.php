<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Performance;
use App\Entity\PerformanceSeat;

/**
 * Builds the seat inventory of a performance: one PerformanceSeat per seat of every seated zone (FR-13).
 * Standing zones have no rows; their capacity is checked by counting tickets.
 *
 * Pure function: it creates objects but does not persist them, so it is unit-testable.
 */
final class PerformanceInventoryFactory
{
    /**
     * @return list<PerformanceSeat>
     */
    public function create(Performance $performance): array
    {
        $layout = $performance->getLayout();
        $layout->assertSeatsAreNotShared();

        $inventory = [];
        foreach ($layout->getZones() as $zone) {
            if ($zone->isStanding()) {
                continue;
            }
            foreach ($zone->getSeats() as $seat) {
                $inventory[] = new PerformanceSeat($performance, $seat, $zone);
            }
        }

        return $inventory;
    }
}
