<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Performance;
use App\Enum\PerformanceStatus;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Performance>
 */
class PerformanceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Performance::class);
    }

    /**
     * Performances shown on the public programme: published, not finished, soonest first (FR-14).
     * Cancelled ones stay visible so buyers learn about the cancellation.
     *
     * @return list<Performance>
     */
    public function findUpcomingPublished(DateTimeImmutable $now): array
    {
        /** @var list<Performance> $performances */
        $performances = $this->createQueryBuilder('p')
            ->addSelect('e')
            ->join('p.event', 'e')
            ->where('p.startsAt >= :now')
            ->andWhere('p.status != :draft')
            ->orderBy('p.startsAt', 'ASC')
            ->setParameter('now', $now)
            ->setParameter('draft', PerformanceStatus::Draft)
            ->getQuery()
            ->getResult();

        return $performances;
    }
}
