<?php

declare(strict_types=1);

namespace App\Service\Sales;

use App\Entity\Performance;
use App\Entity\Ticket;
use App\Entity\User;
use App\Enum\TicketStatus;
use App\Repository\OrderRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Cancels a performance and refunds every paid ticket in full (UC23, BR-13, FR-54).
 *
 * Sales stop first, in their own transaction, so nothing can be sold while refunds run. Each order is
 * then refunded in its own transaction: one failing refund (provider down) never blocks the others and
 * can be retried by running the cancellation again, which only picks orders still holding valid tickets.
 */
final class PerformanceCancellationService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly OrderRepository $orders,
        private readonly RefundService $refunds,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function cancel(Performance $performance, User $admin, string $reason): CancellationReport
    {
        if (!$performance->getStatus()->isFinal()) {
            $performance->cancel($reason);
            $this->entityManager->flush();
        }

        $report = new CancellationReport();
        foreach ($this->orders->findPaidWithValidTicketsFor($performance) as $order) {
            $tickets = array_values($order->getTickets()->filter(
                static fn (Ticket $t): bool => $t->getPerformance() === $performance && TicketStatus::Valid === $t->getStatus(),
            )->toArray());

            try {
                $report->refundedInCents += $this->refunds->refund($order, $tickets, $admin, 'Représentation annulée : '.$reason, override: true);
                ++$report->refundedOrders;
            } catch (Throwable $e) {
                $report->failedOrders[] = $order->getReference();
                $this->logger->error('Refund failed during performance cancellation.', ['order' => $order->getReference(), 'exception' => $e]);
            }
        }

        $this->logger->info('Performance cancelled.', ['performance' => $performance->getId(), 'orders' => $report->refundedOrders, 'failed' => \count($report->failedOrders)]);

        return $report;
    }
}
