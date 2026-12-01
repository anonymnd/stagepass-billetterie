<?php

declare(strict_types=1);

namespace App\Message;

/**
 * Asks the worker to write an order's tickets to the direction's spreadsheet (FR-80).
 *
 * Carries only the id: the handler reloads the current state, so a message processed late or twice
 * still writes the latest truth (idempotent, FR-81).
 */
final readonly class SyncOrderToSpreadsheet
{
    public function __construct(public int $orderId)
    {
    }
}
