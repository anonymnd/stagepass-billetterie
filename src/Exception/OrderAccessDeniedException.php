<?php

declare(strict_types=1);

namespace App\Exception;

/** The person acting on the order does not own it (defence in depth behind the controllers' voters). */
final class OrderAccessDeniedException extends SaleRefusedException
{
    public function __construct()
    {
        parent::__construct('Cette commande ne vous appartient pas.');
    }
}
