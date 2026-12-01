<?php

declare(strict_types=1);

namespace App\Service\SeatMap;

use App\Entity\Performance;
use App\Entity\PerformanceSeat;
use App\Entity\Price;
use App\Entity\TariffType;
use App\Entity\Zone;
use DateTimeImmutable;

/**
 * Turns a performance, its inventory rows and standing-zone counts into a SeatMap (FR-30).
 *
 * Pure function: no database access, so availability rules (an expired hold is free again, BR-02)
 * and tariff filtering are unit-tested without a kernel.
 */
final class SeatMapBuilder
{
    /** Margin around the seats on the drawn map, in map units. */
    private const PADDING = 30;

    /**
     * @param list<PerformanceSeat>      $rows          inventory of the performance
     * @param array<int, int>            $standingTaken zone id => places already taken
     * @param callable(TariffType): bool $tariffFilter  which tariffs the current buyer may choose
     */
    public function build(Performance $performance, array $rows, array $standingTaken, DateTimeImmutable $now, callable $tariffFilter): SeatMap
    {
        $seats = [];
        $maxX = 0;
        $maxY = 0;
        foreach ($rows as $row) {
            $seat = $row->getSeat();
            $seats[] = new SeatView(
                (int) $row->getId(),
                $seat->getLabel(),
                $seat->getPosX(),
                $seat->getPosY(),
                (int) $row->getZone()->getId(),
                $row->isAvailableAt($now),
                $seat->isAccessible(),
            );
            $maxX = max($maxX, $seat->getPosX());
            $maxY = max($maxY, $seat->getPosY());
        }

        $zones = [];
        foreach ($performance->getLayout()->getZones() as $zone) {
            $capacity = $zone->getCapacity();
            $remaining = $zone->isStanding()
                ? max(0, $capacity - ($standingTaken[(int) $zone->getId()] ?? 0))
                : \count(array_filter($seats, static fn (SeatView $s): bool => $s->available && $s->zoneId === (int) $zone->getId()));

            $zones[] = new ZoneView(
                (int) $zone->getId(),
                $zone->getName(),
                $zone->getColor(),
                $zone->isStanding(),
                $capacity,
                $remaining,
                $this->pricesFor($performance, $zone, $tariffFilter),
            );
        }

        return new SeatMap($seats, $zones, $maxX + self::PADDING, $maxY + self::PADDING);
    }

    /**
     * @param callable(TariffType): bool $tariffFilter
     *
     * @return list<PriceView>
     */
    private function pricesFor(Performance $performance, Zone $zone, callable $tariffFilter): array
    {
        $prices = array_values(array_filter(
            $performance->getPrices()->toArray(),
            static fn (Price $p): bool => $p->getZone() === $zone && $tariffFilter($p->getTariffType()),
        ));
        // Highest first: the full price is pre-selected; reduced tariffs are a deliberate choice (proof checked at the door).
        usort($prices, static fn (Price $a, Price $b): int => $b->getAmountInCents() <=> $a->getAmountInCents());

        return array_map(
            static fn (Price $p): PriceView => new PriceView($p->getTariffType()->getCode(), $p->getTariffType()->getLabel(), $p->getAmountInCents()),
            $prices,
        );
    }
}
