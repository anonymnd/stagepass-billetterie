<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Venue;
use DomainException;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class VenueTest extends TestCase
{
    use DomainFixtures;

    protected function setUp(): void
    {
        $this->buildDomain();
    }

    public function testVenueCapacityIsDerivedFromItsSeats(): void
    {
        self::assertSame(4, $this->venue->getCapacity());
    }

    public function testLayoutCapacityAddsSeatsAndStandingPlaces(): void
    {
        self::assertSame(4 + 50, $this->layout->getCapacity());
    }

    public function testSeatLabelIsRowAndNumber(): void
    {
        self::assertSame('A-1', $this->seats[0]->getLabel());
    }

    public function testStandingZoneRequiresACapacity(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->layout->addStandingZone('Pit 2', '#000000', 0);
    }

    public function testStandingZoneCannotContainNumberedSeats(): void
    {
        $this->expectException(DomainException::class);

        $this->pit->addSeat($this->seats[0]);
    }

    public function testZoneRejectsSeatsOfAnotherVenue(): void
    {
        $otherSeat = (new Venue('Other hall', 'Marrakech'))->addSeat('A', 1, 0, 0);

        $this->expectException(DomainException::class);

        $this->orchestra->addSeat($otherSeat);
    }

    public function testASeatCannotBelongToTwoZonesOfTheSameLayout(): void
    {
        $balcony = $this->layout->addSeatedZone('Balcony', '#16A34A');
        $balcony->addSeat($this->seats[0]);

        $this->expectException(DomainException::class);

        $this->layout->assertSeatsAreNotShared();
    }
}
