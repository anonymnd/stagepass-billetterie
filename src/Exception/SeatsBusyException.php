<?php

declare(strict_types=1);

namespace App\Exception;

use Throwable;

/**
 * The seats stayed locked by another sale for too long (lock timeout or deadlock, after one retry).
 * Nothing was held; the buyer can simply try again.
 */
final class SeatsBusyException extends SaleRefusedException
{
    public function __construct(?Throwable $previous = null)
    {
        parent::__construct('Ces places sont en cours de réservation par un autre client. Réessayez dans un instant.', 0, $previous);
    }
}
