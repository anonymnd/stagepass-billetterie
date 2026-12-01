<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Life cycle of a performance (specification, figure "Performance life cycle").
 */
enum PerformanceStatus: string
{
    case Draft = 'DRAFT';
    case OnSale = 'ON_SALE';
    case SoldOut = 'SOLD_OUT';
    case Closed = 'CLOSED';
    case Cancelled = 'CANCELLED';
    case Done = 'DONE';

    /** A cancelled or finished performance never changes again (BR-13). */
    public function isFinal(): bool
    {
        return self::Cancelled === $this || self::Done === $this;
    }
}
