<?php

declare(strict_types=1);

namespace App\Enum;

/** Where a sale happens. Both channels share one seat inventory. */
enum Channel: string
{
    case Online = 'ONLINE';
    case BoxOffice = 'BOX_OFFICE';
}
