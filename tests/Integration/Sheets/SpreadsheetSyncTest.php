<?php

declare(strict_types=1);

namespace App\Tests\Integration\Sheets;

use App\Enum\PaymentMethod;
use App\Exception\PaymentFailedException;
use App\Integration\Sheets\SalesRowMapper;
use App\Message\SyncOrderToSpreadsheet;
use App\MessageHandler\SyncOrderToSpreadsheetHandler;
use App\Payment\SimulatedPaymentGateway;
use App\Repository\OrderRepository;
use App\Service\Sales\CheckoutService;
use App\Service\Sales\HoldRequest;
use App\Service\Sales\RefundService;
use App\Service\Sales\SeatHoldService;
use App\Tests\Double\InMemorySpreadsheet;
use App\Tests\Integration\SalesTestCase;
use LogicException;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/**
 * Level 4: every paid order and every refund queues a sync message; the worker's handler upserts the
 * order's rows, so replaying a message never duplicates a line (FR-80, FR-81).
 */
final class SpreadsheetSyncTest extends SalesTestCase
{
    private InMemoryTransport $queue;
    private InMemorySpreadsheet $sheet;
    private SyncOrderToSpreadsheetHandler $handler;

    protected function setUp(): void
    {
        parent::setUp();
        $container = self::getContainer();
        $queue = $container->get('messenger.transport.async');
        self::assertInstanceOf(InMemoryTransport::class, $queue);
        $this->queue = $queue;
        $this->sheet = new InMemorySpreadsheet();
        $this->handler = new SyncOrderToSpreadsheetHandler($container->get(OrderRepository::class), new SalesRowMapper(), $this->sheet);
    }

    public function testAPaidOrderIsQueuedThenWrittenOneRowPerTicket(): void
    {
        $order = $this->buy(['A-1', 'A-2']);

        $messages = $this->queuedMessages();
        self::assertCount(1, $messages);
        self::assertSame($order->getId(), $messages[0]->orderId);

        ($this->handler)($messages[0]);
        self::assertCount(2, $this->sheet->rows);
    }

    public function testARefundUpdatesTheSameRowsInsteadOfAddingNewOnes(): void
    {
        $order = $this->buy(['A-1', 'A-2']);
        $first = $order->getTickets()->first() ?: throw new LogicException();
        self::getContainer()->get(RefundService::class)->refund($order, [$first], $this->customer, 'Empêchement');

        foreach ($this->queuedMessages() as $message) {
            ($this->handler)($message);
        }
        ($this->handler)(new SyncOrderToSpreadsheet((int) $order->getId())); // a replayed message

        self::assertCount(2, $this->sheet->rows, 'Still one row per ticket after a refund and a replay.');
        self::assertSame('Remboursé', $this->sheet->rows[$first->getCode()->toRfc4122()][8]);
        self::assertSame(200, $this->sheet->rows[$first->getCode()->toRfc4122()][10]);
    }

    public function testARefusedPaymentQueuesNothing(): void
    {
        $order = self::getContainer()->get(SeatHoldService::class)->hold(HoldRequest::online($this->performance, $this->customer, $this->seats(['B-1'])));

        try {
            self::getContainer()->get(CheckoutService::class)->pay($order, $this->customer, PaymentMethod::CardSimulated, SimulatedPaymentGateway::TOKEN_DECLINED);
        } catch (PaymentFailedException) {
        }

        self::assertSame([], $this->queuedMessages());
    }

    public function testTheHandlerIgnoresOrdersThatWereNeverPaid(): void
    {
        $order = self::getContainer()->get(SeatHoldService::class)->hold(HoldRequest::online($this->performance, $this->customer, $this->seats(['B-2'])));

        ($this->handler)(new SyncOrderToSpreadsheet((int) $order->getId()));

        self::assertSame(0, $this->sheet->writes);
    }

    /**
     * @param list<string> $labels
     */
    private function buy(array $labels): \App\Entity\Order
    {
        $container = self::getContainer();
        $order = $container->get(SeatHoldService::class)->hold(HoldRequest::online($this->performance, $this->customer, $this->seats($labels)));

        return $container->get(CheckoutService::class)->pay($order, $this->customer, PaymentMethod::CardSimulated, SimulatedPaymentGateway::TOKEN_SUCCESS);
    }

    /**
     * @return list<SyncOrderToSpreadsheet>
     */
    private function queuedMessages(): array
    {
        $messages = [];
        foreach ($this->queue->getSent() as $envelope) {
            $message = $envelope->getMessage();
            if ($message instanceof SyncOrderToSpreadsheet) {
                $messages[] = $message;
            }
        }

        return $messages;
    }
}
