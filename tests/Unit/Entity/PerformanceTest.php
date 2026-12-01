<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Performance;
use App\Entity\Venue;
use App\Enum\PerformanceStatus;
use DateTimeImmutable;
use DomainException;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PerformanceTest extends TestCase
{
    use DomainFixtures;

    protected function setUp(): void
    {
        $this->buildDomain();
    }

    public function testSalesMustOpenBeforeTheyClose(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Performance($this->event, $this->layout, new DateTimeImmutable('2026-12-12 20:30'), new DateTimeImmutable('2026-12-12 20:00'), new DateTimeImmutable('2026-12-12 19:00'));
    }

    public function testSalesCannotCloseAfterTheShowStarts(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Performance($this->event, $this->layout, new DateTimeImmutable('2026-12-12 20:30'), new DateTimeImmutable('2026-11-01'), new DateTimeImmutable('2026-12-12 21:00'));
    }

    public function testPublishingRequiresAPriceForEveryZone(): void
    {
        $this->priceFor($this->orchestra);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Pit');

        $this->performance->publish();
    }

    public function testPublishingPutsThePerformanceOnSale(): void
    {
        $this->priceFor($this->orchestra);
        $this->priceFor($this->pit, 8000);

        $this->performance->publish();

        self::assertSame(PerformanceStatus::OnSale, $this->performance->getStatus());
    }

    public function testSettingAPriceTwiceUpdatesTheExistingOne(): void
    {
        $this->priceFor($this->orchestra, 15000);
        $this->priceFor($this->orchestra, 18000);

        self::assertCount(1, $this->performance->getPrices());
        self::assertSame(18000, $this->performance->getPrices()->first()->getAmountInCents());
    }

    public function testAPriceCannotTargetAZoneOfAnotherLayout(): void
    {
        $foreignZone = (new Venue('Other', 'x'))->addLayout('L')->addSeatedZone('Z', '#000000');

        $this->expectException(DomainException::class);

        $this->performance->setPrice($foreignZone, $this->full, 1000);
    }

    public function testACancelledPerformanceCannotBeCancelledAgain(): void
    {
        $this->performance->cancel('Artist ill');

        self::assertSame(PerformanceStatus::Cancelled, $this->performance->getStatus());
        $this->expectException(DomainException::class);

        $this->performance->cancel('Again');
    }

    /**
     * BR-07: tickets are sold only while the performance is ON_SALE and inside its sales window
     * (opens 2026-11-01 10:00, closes 2026-12-12 20:00).
     */
    #[DataProvider('salesWindowCases')]
    public function testIsOnSaleOnlyInsideTheSalesWindow(string $now, bool $published, bool $expected): void
    {
        $this->priceFor($this->orchestra);
        $this->priceFor($this->pit, 8000);
        if ($published) {
            $this->performance->publish();
        }

        self::assertSame($expected, $this->performance->isOnSale(new DateTimeImmutable($now)));
    }

    /**
     * @return iterable<string, array{string, bool, bool}>
     */
    public static function salesWindowCases(): iterable
    {
        yield 'draft is never on sale' => ['2026-12-01 12:00', false, false];
        yield 'before opening' => ['2026-10-31 23:59', true, false];
        yield 'exactly at opening' => ['2026-11-01 10:00', true, true];
        yield 'inside the window' => ['2026-12-01 12:00', true, true];
        yield 'exactly at closing' => ['2026-12-12 20:00', true, false];
        yield 'after closing' => ['2026-12-12 20:15', true, false];
    }

    public function testAPerformanceIsCompletedOnlyAfterItEnds(): void
    {
        $this->priceFor($this->orchestra);
        $this->priceFor($this->pit, 8000);
        $this->performance->publish();

        // Starts 20:30 and lasts 120 minutes: ends at 22:30.
        try {
            $this->performance->complete(new DateTimeImmutable('2026-12-12 22:29'));
            self::fail('Completed before the end.');
        } catch (DomainException) {
        }

        $this->performance->complete(new DateTimeImmutable('2026-12-12 22:30'));
        self::assertSame(PerformanceStatus::Done, $this->performance->getStatus());
    }

    public function testACancelledPerformanceIsNotOnSale(): void
    {
        $this->priceFor($this->orchestra);
        $this->priceFor($this->pit, 8000);
        $this->performance->publish();
        $this->performance->cancel('Storm');

        self::assertFalse($this->performance->isOnSale(new DateTimeImmutable('2026-12-01 12:00')));
    }
}
