<?php

declare(strict_types=1);

namespace App\Service\Sales;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Repository\OrderRepository;
use App\Repository\PerformanceSeatRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Releases the seats of pending orders whose hold has expired and marks those orders EXPIRED (BR-03).
 *
 * Holds are also checked lazily (an expired hold counts as available in SeatHoldService), so this job
 * keeps the seat map and the statistics accurate rather than guaranteeing correctness on its own.
 */
final class ExpiredHoldReleaser
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly OrderRepository $orders,
        private readonly PerformanceSeatRepository $seats,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @return int number of orders expired
     */
    public function releaseExpired(int $batchSize = 100): int
    {
        $now = $this->clock->now();
        $expired = 0;

        foreach ($this->orders->findExpiredPending($now, $batchSize) as $order) {
            if ($this->expire($order)) {
                ++$expired;
            }
        }

        return $expired;
    }

    /**
     * One transaction per order: a failure on one order never blocks the others.
     */
    private function expire(Order $order): bool
    {
        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();

        try {
            // Re-read under lock: the buyer may have paid between the query and now.
            $this->entityManager->refresh($order, LockMode::PESSIMISTIC_WRITE);
            if (OrderStatus::Pending !== $order->getStatus() || !$order->isExpiredAt($this->clock->now())) {
                $connection->commit();

                return false;
            }

            foreach ($this->seats->lockHeldBy($order) as $row) {
                $row->release();
            }
            $order->expire();
            $this->entityManager->flush();
            $connection->commit();
        } catch (Throwable $e) {
            $connection->rollBack();
            $this->logger->error('Could not release an expired hold.', ['order' => $order->getReference(), 'exception' => $e]);

            return false;
        }

        $this->logger->info('Hold expired, seats released.', ['order' => $order->getReference()]);

        return true;
    }
}
