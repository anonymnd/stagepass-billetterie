<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Performance;
use App\Entity\Ticket;
use App\Entity\Zone;
use App\Enum\OrderStatus;
use App\Enum\TicketStatus;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Ticket>
 */
class TicketRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Ticket::class);
    }

    /**
     * Places taken in a zone: tickets of paid orders plus tickets of pending orders whose hold is still running.
     * Used for standing zones, which have no seat rows to lock (BR-05).
     */
    public function countTakenInZone(Performance $performance, Zone $zone, DateTimeImmutable $now): int
    {
        return (int) $this->createQueryBuilder('t')
            ->select('COUNT(t.id)')
            ->join('t.order', 'o')
            ->where('t.performance = :performance')
            ->andWhere('t.zone = :zone')
            ->andWhere('t.status IN (:active)')
            ->andWhere('o.status IN (:paid) OR (o.status = :pending AND o.expiresAt > :now)')
            ->setParameter('performance', $performance)
            ->setParameter('zone', $zone)
            ->setParameter('active', [TicketStatus::Valid, TicketStatus::Used])
            ->setParameter('paid', [OrderStatus::Paid, OrderStatus::PartiallyRefunded])
            ->setParameter('pending', OrderStatus::Pending)
            ->setParameter('now', $now)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
