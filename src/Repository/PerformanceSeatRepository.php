<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Order;
use App\Entity\Performance;
use App\Entity\PerformanceSeat;
use App\Enum\SeatStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<PerformanceSeat>
 */
class PerformanceSeatRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PerformanceSeat::class);
    }

    /**
     * Inventory of a performance with seats and zones, in one query, for the seat map (no lock: read only).
     *
     * @return list<PerformanceSeat>
     */
    public function findForMap(Performance $performance): array
    {
        /** @var list<PerformanceSeat> $rows */
        $rows = $this->createQueryBuilder('ps')
            ->addSelect('s', 'z')
            ->join('ps.seat', 's')
            ->join('ps.zone', 'z')
            ->where('ps.performance = :performance')
            ->orderBy('s.rowLabel', 'ASC')
            ->addOrderBy('s.number', 'ASC')
            ->setParameter('performance', $performance)
            ->getQuery()
            ->getResult();

        return $rows;
    }

    /**
     * Loads and locks (SELECT ... FOR UPDATE) the requested inventory rows of one performance.
     * Must run inside a transaction. Rows are locked in ascending id order so that two buyers
     * selecting overlapping seats always lock in the same order and cannot deadlock.
     *
     * @param list<int> $ids
     *
     * @return list<PerformanceSeat>
     */
    public function lockForHold(Performance $performance, array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        /** @var list<PerformanceSeat> $rows */
        $rows = $this->createQueryBuilder('ps')
            ->addSelect('s', 'z')
            ->join('ps.seat', 's')
            ->join('ps.zone', 'z')
            ->where('ps.performance = :performance')
            ->andWhere('ps.id IN (:ids)')
            ->orderBy('ps.id', 'ASC')
            ->setParameter('performance', $performance)
            ->setParameter('ids', $ids)
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getResult();

        return $rows;
    }

    /**
     * Locks inventory rows by id (ascending order, see lockForHold), e.g. to release refunded seats.
     *
     * @param list<int> $ids
     *
     * @return list<PerformanceSeat>
     */
    public function lockByIds(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        /** @var list<PerformanceSeat> $rows */
        $rows = $this->createQueryBuilder('ps')
            ->where('ps.id IN (:ids)')
            ->orderBy('ps.id', 'ASC')
            ->setParameter('ids', $ids)
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getResult();

        return $rows;
    }

    /**
     * Locks the seats still held by an order, to release them.
     *
     * @return list<PerformanceSeat>
     */
    public function lockHeldBy(Order $order): array
    {
        /** @var list<PerformanceSeat> $rows */
        $rows = $this->createQueryBuilder('ps')
            ->where('ps.order = :order')
            ->andWhere('ps.status = :held')
            ->orderBy('ps.id', 'ASC')
            ->setParameter('order', $order)
            ->setParameter('held', SeatStatus::Held)
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getResult();

        return $rows;
    }
}
