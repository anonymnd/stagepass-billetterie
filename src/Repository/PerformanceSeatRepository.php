<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\PerformanceSeat;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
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
}
