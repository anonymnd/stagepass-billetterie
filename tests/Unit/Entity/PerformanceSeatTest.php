<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Enum\SeatStatus;
use DateTimeImmutable;
use DomainException;
use PHPUnit\Framework\TestCase;

/**
 * BR-02 / BR-03: seat holds and their expiry, at the entity level.
 * Concurrency itself (two transactions racing) is covered by integration tests against MySQL.
 */
final class PerformanceSeatTest extends TestCase
{
    use DomainFixtures;

    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->buildDomain();
        $this->now = new DateTimeImmutable('2026-12-01 18:00');
    }

    public function testAnAvailableSeatCanBeHeld(): void
    {
        $seat = $this->inventoryFor($this->seats[0]);
        $order = $this->onlineOrder();

        $seat->hold($order, $this->now->modify('+10 minutes'), $this->now);

        self::assertSame(SeatStatus::Held, $seat->getStatus());
        self::assertSame($order, $seat->getOrder());
    }

    public function testAHeldSeatCannotBeHeldByAnotherOrder(): void
    {
        $seat = $this->inventoryFor($this->seats[0]);
        $seat->hold($this->onlineOrder(), $this->now->modify('+10 minutes'), $this->now);

        $this->expectException(DomainException::class);

        $seat->hold($this->onlineOrder(), $this->now->modify('+10 minutes'), $this->now->modify('+5 minutes'));
    }

    public function testAnExpiredHoldCanBeTakenOver(): void
    {
        $seat = $this->inventoryFor($this->seats[0]);
        $seat->hold($this->onlineOrder(), $this->now->modify('+10 minutes'), $this->now);
        $later = $this->now->modify('+11 minutes');
        $second = $this->onlineOrder();

        $seat->hold($second, $later->modify('+10 minutes'), $later);

        self::assertSame($second, $seat->getOrder());
    }

    public function testOnlyTheHoldingOrderCanBuyTheSeat(): void
    {
        $seat = $this->inventoryFor($this->seats[0]);
        $seat->hold($this->onlineOrder(), $this->now->modify('+10 minutes'), $this->now);

        $this->expectException(DomainException::class);

        $seat->sell($this->onlineOrder());
    }

    public function testASoldSeatIsNeverAvailable(): void
    {
        $seat = $this->inventoryFor($this->seats[0]);
        $order = $this->onlineOrder();
        $seat->hold($order, $this->now->modify('+10 minutes'), $this->now);
        $seat->sell($order);

        self::assertSame(SeatStatus::Sold, $seat->getStatus());
        self::assertFalse($seat->isAvailableAt($this->now->modify('+1 day')));
    }

    public function testReleasingFreesTheSeat(): void
    {
        $seat = $this->inventoryFor($this->seats[0]);
        $seat->hold($this->onlineOrder(), $this->now->modify('+10 minutes'), $this->now);

        $seat->release();

        self::assertSame(SeatStatus::Available, $seat->getStatus());
        self::assertNull($seat->getOrder());
    }

    public function testABlockedSeatCannotBeHeld(): void
    {
        $seat = $this->inventoryFor($this->seats[0]);
        $seat->block();

        $this->expectException(DomainException::class);

        $seat->hold($this->onlineOrder(), $this->now->modify('+10 minutes'), $this->now);
    }
}
