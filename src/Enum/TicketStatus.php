<?php

declare(strict_types=1);

namespace App\Enum;

enum TicketStatus: string
{
    case Valid = 'VALID';
    case Used = 'USED';
    case Cancelled = 'CANCELLED';
    case Refunded = 'REFUNDED';
}
