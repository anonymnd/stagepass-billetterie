<?php

declare(strict_types=1);

namespace App\Service\SeatMap;

use App\Entity\Performance;
use App\Entity\TariffType;
use App\Entity\User;
use App\Enum\Channel;
use App\Repository\PerformanceSeatRepository;
use App\Repository\TicketRepository;
use App\Service\Sales\TariffPolicy;
use Psr\Clock\ClockInterface;

/**
 * Loads what a seat map needs from the database and builds it for a given buyer and sales channel.
 * Online, visitors see the public tariffs; at the box office, the cashier sees the tariffs their role allows.
 */
final class SeatMapProvider
{
    public function __construct(
        private readonly PerformanceSeatRepository $inventory,
        private readonly TicketRepository $tickets,
        private readonly SeatMapBuilder $builder,
        private readonly TariffPolicy $tariffPolicy,
        private readonly ClockInterface $clock,
    ) {
    }

    public function forPerformance(Performance $performance, ?User $actor, Channel $channel): SeatMap
    {
        $now = $this->clock->now();

        $standingTaken = [];
        foreach ($performance->getLayout()->getZones() as $zone) {
            if ($zone->isStanding()) {
                $standingTaken[(int) $zone->getId()] = $this->tickets->countTakenInZone($performance, $zone, $now);
            }
        }

        $filter = null !== $actor
            ? fn (TariffType $t): bool => $this->tariffPolicy->isAllowed($t, $channel, $actor)
            : static fn (TariffType $t): bool => $t->isAvailableOn($channel) && $t->isAllowedFor([User::ROLE_CUSTOMER]);

        return $this->builder->build($performance, $this->inventory->findForMap($performance), $standingTaken, $now, $filter);
    }
}
