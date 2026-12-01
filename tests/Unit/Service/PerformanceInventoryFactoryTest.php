<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\PerformanceSeat;
use App\Enum\SeatStatus;
use App\Service\PerformanceInventoryFactory;
use App\Tests\Unit\Entity\DomainFixtures;
use DomainException;
use PHPUnit\Framework\TestCase;

final class PerformanceInventoryFactoryTest extends TestCase
{
    use DomainFixtures;

    protected function setUp(): void
    {
        $this->buildDomain();
    }

    public function testCreatesOneAvailableRowPerSeatOfSeatedZones(): void
    {
        $inventory = (new PerformanceInventoryFactory())->create($this->performance);

        self::assertCount(4, $inventory, 'Four seats in the orchestra; the standing pit has no rows.');
        foreach ($inventory as $row) {
            self::assertSame(SeatStatus::Available, $row->getStatus());
            self::assertSame($this->orchestra, $row->getZone());
        }
        $labels = array_map(static fn (PerformanceSeat $r): string => $r->getSeat()->getLabel(), $inventory);
        self::assertSame(['A-1', 'A-2', 'B-1', 'B-2'], $labels);
    }

    public function testRefusesALayoutWhereASeatHasTwoPrices(): void
    {
        $this->layout->addSeatedZone('Balcony', '#16A34A')->addSeat($this->seats[0]);

        $this->expectException(DomainException::class);

        (new PerformanceInventoryFactory())->create($this->performance);
    }
}
