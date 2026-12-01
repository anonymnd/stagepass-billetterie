<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\PerformanceSeat;
use App\Entity\TariffType;
use App\Entity\User;
use App\Enum\Channel;
use App\Service\SeatMap\SeatMapBuilder;
use App\Tests\Unit\Entity\DomainFixtures;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

final class SeatMapBuilderTest extends TestCase
{
    use DomainFixtures;

    /** @var list<PerformanceSeat> */
    private array $rows = [];

    protected function setUp(): void
    {
        $this->buildDomain();
        $this->priceFor($this->orchestra, 20000);
        $this->performance->setPrice($this->orchestra, $this->invitation, 0);
        $this->priceFor($this->pit, 9000);

        $id = 1;
        foreach ($this->seats as $seat) {
            $row = $this->inventoryFor($seat);
            (new ReflectionProperty(PerformanceSeat::class, 'id'))->setValue($row, $id++);
            $this->rows[] = $row;
        }
        $zoneId = 1;
        foreach ([$this->orchestra, $this->pit] as $zone) {
            (new ReflectionProperty($zone::class, 'id'))->setValue($zone, $zoneId++);
        }
    }

    public function testAHeldSeatIsShownTakenUntilItsHoldExpires(): void
    {
        $now = new DateTimeImmutable('2026-12-01 18:00');
        $this->rows[0]->hold($this->onlineOrder(), $now->modify('+10 minutes'), $now);

        $during = $this->build($now->modify('+5 minutes'));
        $after = $this->build($now->modify('+11 minutes'));

        self::assertFalse($during->seats[0]->available);
        self::assertTrue($after->seats[0]->available, 'An expired hold is free again (BR-02).');
        self::assertSame(3, $during->zone(1)?->remaining);
    }

    public function testStandingZonesShowTheirRemainingPlaces(): void
    {
        $map = $this->build(new DateTimeImmutable('2026-12-01 18:00'), [2 => 48]);

        self::assertSame(2, $map->zone(2)?->remaining);
        self::assertSame(4 + 2, $map->availableCount());
    }

    public function testOnlyTariffsAllowedForTheBuyerAreOffered(): void
    {
        $customerOnline = static fn (TariffType $t): bool => $t->isAvailableOn(Channel::Online) && $t->isAllowedFor([User::ROLE_CUSTOMER]);

        $map = $this->build(new DateTimeImmutable('2026-12-01 18:00'), [], $customerOnline);

        $codes = array_map(static fn ($p): string => $p->tariffCode, $map->zone(1)?->prices ?? []);
        self::assertSame(['FULL'], $codes, 'The free invitation tariff is never offered online.');
        self::assertSame(20000, $map->zone(1)?->lowestPriceInCents());
    }

    public function testMapSizeFitsTheSeatsWithAMargin(): void
    {
        $map = $this->build(new DateTimeImmutable('2026-12-01 18:00'));

        self::assertSame(60 + 30, $map->width);
        self::assertSame(30 + 30, $map->height);
    }

    /**
     * @param array<int, int>                   $standingTaken
     * @param (callable(TariffType): bool)|null $filter
     */
    private function build(DateTimeImmutable $now, array $standingTaken = [], ?callable $filter = null): \App\Service\SeatMap\SeatMap
    {
        return (new SeatMapBuilder())->build($this->performance, $this->rows, $standingTaken, $now, $filter ?? static fn (): bool => true);
    }
}
