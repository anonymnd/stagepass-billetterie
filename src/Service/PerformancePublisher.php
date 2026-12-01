<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Performance;
use Doctrine\ORM\EntityManagerInterface;
use Throwable;

/**
 * Publishes a performance: opens it for sale (BR-15) and creates its seat inventory (FR-13) atomically.
 */
final class PerformancePublisher
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly PerformanceInventoryFactory $inventoryFactory,
    ) {
    }

    public function publish(Performance $performance): int
    {
        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();

        try {
            $performance->publish();
            $rows = $this->inventoryFactory->create($performance);
            foreach ($rows as $row) {
                $this->entityManager->persist($row);
            }
            $this->entityManager->flush();
            $connection->commit();
        } catch (Throwable $e) {
            $connection->rollBack();
            throw $e;
        }

        return \count($rows);
    }
}
