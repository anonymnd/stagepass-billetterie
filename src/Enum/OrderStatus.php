<?php

declare(strict_types=1);

namespace App\Enum;

/** Life cycle of an order (specification, figure "Order life cycle"). */
enum OrderStatus: string
{
    case Pending = 'PENDING';
    case Paid = 'PAID';
    case Expired = 'EXPIRED';
    case Cancelled = 'CANCELLED';
    case PartiallyRefunded = 'PARTIALLY_REFUNDED';
    case Refunded = 'REFUNDED';

    /** Paid orders hold valid tickets, even when some of them were refunded. */
    public function isPaid(): bool
    {
        return self::Paid === $this || self::PartiallyRefunded === $this;
    }
}
