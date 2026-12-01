<?php

declare(strict_types=1);

namespace App\Exception;

/** The performance is not on sale at this moment (BR-07). */
final class SalesClosedException extends SaleRefusedException
{
    public function __construct()
    {
        parent::__construct('La vente n\'est pas ouverte pour cette représentation.');
    }
}
