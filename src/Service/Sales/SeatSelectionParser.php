<?php

declare(strict_types=1);

namespace App\Service\Sales;

use App\Entity\Performance;
use Symfony\Component\HttpFoundation\Request;

/**
 * Reads the seat-map form (shared by the public site and the box office) into typed selections.
 *
 *  - seats[<performanceSeatId>] = <tariff code>
 *  - standing[<zoneId>][<tariff code>] = <quantity>
 *
 * Anything malformed is ignored here; SeatHoldService validates the selection itself.
 */
final class SeatSelectionParser
{
    /**
     * @return array<int, string>
     */
    public function seats(Request $request): array
    {
        $selection = [];
        foreach ($request->request->all('seats') as $id => $tariffCode) {
            if (ctype_digit((string) $id) && \is_string($tariffCode) && '' !== $tariffCode) {
                $selection[(int) $id] = $tariffCode;
            }
        }

        return $selection;
    }

    /**
     * @return list<StandingSelection>
     */
    public function standing(Performance $performance, Request $request): array
    {
        $posted = $request->request->all('standing');
        $selection = [];
        foreach ($performance->getLayout()->getZones() as $zone) {
            if (!$zone->isStanding()) {
                continue;
            }
            $quantities = $posted[(int) $zone->getId()] ?? [];
            foreach (\is_array($quantities) ? $quantities : [] as $tariffCode => $quantity) {
                $quantity = (int) $quantity;
                if ($quantity > 0) {
                    $selection[] = new StandingSelection($zone, (string) $tariffCode, $quantity);
                }
            }
        }

        return $selection;
    }
}
