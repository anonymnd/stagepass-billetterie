<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Entity\Order;
use App\Integration\Sheets\SalesRowMapper;
use App\Integration\Sheets\SpreadsheetClientInterface;
use App\Message\SyncOrderToSpreadsheet;
use App\Repository\OrderRepository;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Writes an order's current state to the spreadsheet (sequence "asynchronous spreadsheet sync").
 * Runs in the worker, never during the buyer's request, so Google being slow or down never affects a sale (FR-82).
 */
#[AsMessageHandler]
final class SyncOrderToSpreadsheetHandler
{
    public function __construct(
        private readonly OrderRepository $orders,
        private readonly SalesRowMapper $mapper,
        private readonly SpreadsheetClientInterface $spreadsheet,
    ) {
    }

    public function __invoke(SyncOrderToSpreadsheet $message): void
    {
        $order = $this->orders->find($message->orderId);

        // Only sales and refunds go to the direction's sheet; abandoned baskets never do.
        if (!$order instanceof Order || null === $order->getPaidAt()) {
            return;
        }

        $this->spreadsheet->upsertRows($this->mapper->rowsFor($order));
    }
}
