<?php

declare(strict_types=1);

namespace App\Service\SeatMap;

final readonly class SeatView
{
    public function __construct(
        public int $id,
        public string $label,
        public int $x,
        public int $y,
        public int $zoneId,
        public bool $available,
        public bool $accessible,
    ) {
    }
}
