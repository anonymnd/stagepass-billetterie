<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Order;
use App\Enum\OrderStatus;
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
