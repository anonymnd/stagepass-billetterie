<?php

declare(strict_types=1);

namespace App\Service\SeatMap;

/**
 * Read model of a performance's seat map: what the seat-map page needs, nothing more.
 * Built once per request; templates never touch entities or compute availability themselves.
 */
final readonly class SeatMap
{
    /**
     * @param list<SeatView> $seats
     * @param list<ZoneView> $zones
     */
    public function __construct(
        public array $seats,
        public array $zones,
        public int $width,
        public int $height,
    ) {
    }

    public function availableCount(): int
    {
        $seated = \count(array_filter($this->seats, static fn (SeatView $s): bool => $s->available));
        $standing = array_sum(array_map(static fn (ZoneView $z): int => $z->standing ? $z->remaining : 0, $this->zones));

        return $seated + $standing;
    }

    public function zone(int $id): ?ZoneView
    {
        foreach ($this->zones as $zone) {
            if ($zone->id === $id) {
                return $zone;
            }
        }

        return null;
    }
}
