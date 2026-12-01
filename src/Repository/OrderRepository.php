<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Order;
use App\Entity\Performance;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Enum\TicketStatus;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Order>
 */
class OrderRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Order::class);
    }

    /**
     * A customer's orders for "My orders" (FR-62): paid or refunded, newest first.
     * Abandoned baskets (expired, cancelled before payment) are not shown.
     *
     * @return list<Order>
     */
    public function findForCustomer(User $customer): array
    {
        /** @var list<Order> $orders */
        $orders = $this->createQueryBuilder('o')
            ->where('o.customer = :customer')
            ->andWhere('o.status IN (:shown)')
            ->orderBy('o.createdAt', 'DESC')
            ->setParameter('customer', $customer)
            ->setParameter('shown', [OrderStatus::Paid, OrderStatus::PartiallyRefunded, OrderStatus::Refunded])
            ->getQuery()
            ->getResult();

        return $orders;
    }

    /**
     * Paid orders that still hold valid tickets for a performance: the ones to refund if it is cancelled.
     *
     * @return list<Order>
     */
    public function findPaidWithValidTicketsFor(Performance $performance): array
    {
        /** @var list<Order> $orders */
        $orders = $this->createQueryBuilder('o')
            ->distinct()
            ->join('o.tickets', 't')
            ->where('t.performance = :performance')
            ->andWhere('t.status = :valid')
            ->andWhere('o.status IN (:paid)')
            ->setParameter('performance', $performance)
            ->setParameter('valid', TicketStatus::Valid)
            ->setParameter('paid', [OrderStatus::Paid, OrderStatus::PartiallyRefunded])
            ->getQuery()
            ->getResult();

        return $orders;
    }

    /**
     * Pending orders whose hold has run out (uses idx_order_status_expires).
     *
     * @return list<Order>
     */
    public function findExpiredPending(DateTimeImmutable $now, int $limit = 100): array
    {
        /** @var list<Order> $orders */
        $orders = $this->createQueryBuilder('o')
            ->where('o.status = :pending')
            ->andWhere('o.expiresAt <= :now')
            ->orderBy('o.expiresAt', 'ASC')
            ->setMaxResults($limit)
            ->setParameter('pending', OrderStatus::Pending)
            ->setParameter('now', $now)
            ->getQuery()
            ->getResult();

        return $orders;
    }
}
