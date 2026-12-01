<?php

declare(strict_types=1);

namespace App\Enum;

enum EventCategory: string
{
    case Concert = 'CONCERT';
    case Theatre = 'THEATRE';
    case Conference = 'CONFERENCE';
    case Other = 'OTHER';

    public function label(): string
    {
        return match ($this) {
            self::Concert => 'Concert',
            self::Theatre => 'Théâtre',
            self::Conference => 'Conférence',
            self::Other => 'Autre',
        };
    }
}
