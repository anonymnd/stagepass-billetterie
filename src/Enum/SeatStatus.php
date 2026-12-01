<?php

declare(strict_types=1);

namespace App\Enum;

/** State of one seat for one performance (specification, figure "Seat inventory life cycle"). */
enum SeatStatus: string
{
    case Available = 'AVAILABLE';
    case Held = 'HELD';
    case Sold = 'SOLD';
    case Blocked = 'BLOCKED';
}
