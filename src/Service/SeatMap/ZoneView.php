<?php

declare(strict_types=1);

namespace App\Service\SeatMap;

final readonly class ZoneView
{
    /**
     * @param list<PriceView> $prices tariffs the current buyer may choose, highest price first
     */
    public function __construct(
        public int $id,
        public string $name,
        public string $color,
        public bool $standing,
        public int $capacity,
        public int $remaining,
        public array $prices,
    ) {
    }

    public function lowestPriceInCents(): ?int
    {
        return [] === $this->prices ? null : min(array_map(static fn (PriceView $p): int => $p->amountInCents, $this->prices));
    }
}
