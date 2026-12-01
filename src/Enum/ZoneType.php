<?php

declare(strict_types=1);

namespace App\Enum;

enum ZoneType: string
{
    /** Numbered seats, sold individually. */
    case Seated = 'SEATED';

    /** Standing area: no seat numbers, only a capacity. */
    case Standing = 'STANDING';
}
