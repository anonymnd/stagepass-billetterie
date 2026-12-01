<?php

declare(strict_types=1);

namespace App\Service\Sales;

/** Outcome of a performance cancellation, shown to the administrator. */
final class CancellationReport
{
    public int $refundedOrders = 0;
    public int $refundedInCents = 0;

    /** @var list<string> references of orders whose refund failed and must be retried */
    public array $failedOrders = [];

    public function isComplete(): bool
    {
        return [] === $this->failedOrders;
    }
}
