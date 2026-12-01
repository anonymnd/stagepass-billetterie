<?php

declare(strict_types=1);

namespace App\Service\SeatMap;

final readonly class PriceView
{
    public function __construct(
        public string $tariffCode,
        public string $tariffLabel,
        public int $amountInCents,
    ) {
    }
}
