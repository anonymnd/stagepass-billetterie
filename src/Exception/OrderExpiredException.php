<?php

declare(strict_types=1);

namespace App\Exception;

/** The hold ran out before payment (BR-04). The seats are released. */
final class OrderExpiredException extends SaleRefusedException
{
    public function __construct()
    {
        parent::__construct('Le délai de réservation est dépassé et vos places ont été libérées. Choisissez-les à nouveau.');
    }
}
