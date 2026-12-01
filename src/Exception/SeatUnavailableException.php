<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * One or more seats were taken by someone else (BR-01, BR-02). Nothing was held.
 */
final class SeatUnavailableException extends SaleRefusedException
{
    /**
     * @param list<string> $seatLabels
     */
    public function __construct(private readonly array $seatLabels)
    {
        parent::__construct(\sprintf(
            1 === \count($seatLabels)
                ? 'La place %s vient d\'être prise. Choisissez une autre place.'
                : 'Les places %s viennent d\'être prises. Choisissez d\'autres places.',
            implode(', ', $seatLabels),
        ));
    }

    /**
     * @return list<string>
     */
    public function getSeatLabels(): array
    {
        return $this->seatLabels;
    }
}
