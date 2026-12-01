<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Event;
use App\Entity\Order;
use App\Entity\Performance;
use App\Entity\PerformanceSeat;
use App\Entity\Price;
use App\Entity\Seat;
use App\Entity\SeatingLayout;
use App\Entity\TariffType;
use App\Entity\User;
use App\Entity\Venue;
use App\Entity\Zone;
use App\Enum\Channel;
use App\Enum\EventCategory;
use DateTimeImmutable;

/**
 * Small in-memory object graph for unit tests: one venue with 4 seats, one layout with a seated
 * zone (rows A-B) and a standing pit, one performance on 12 December 2026 at 20:30.
 */
trait DomainFixtures
{
    protected Venue $venue;
    protected SeatingLayout $layout;
    protected Zone $orchestra;
    protected Zone $pit;
    protected Event $event;
    protected Performance $performance;
    protected TariffType $full;
    protected TariffType $invitation;
    protected User $customer;

    /** @var list<Seat> */
    protected array $seats = [];

    protected function buildDomain(): void
    {
        $this->venue = new Venue('Théâtre Agadir', '1 avenue Hassan II, Agadir');
        foreach (['A', 'B'] as $y => $row) {
            foreach ([1, 2] as $number) {
                $this->seats[] = $this->venue->addSeat($row, $number, $number * 30, $y * 30);
            }
        }

        $this->layout = $this->venue->addLayout('All seated');
        $this->orchestra = $this->layout->addSeatedZone('Orchestra', '#2563EB');
        foreach ($this->seats as $seat) {
            $this->orchestra->addSeat($seat);
        }
        $this->pit = $this->layout->addStandingZone('Pit', '#D97706', 50);

        $this->event = new Event('Gnawa Night', EventCategory::Concert, 'Fusion concert.', 120);
        $this->performance = $this->event->schedule(
            $this->layout,
            new DateTimeImmutable('2026-12-12 20:30'),
            new DateTimeImmutable('2026-11-01 10:00'),
            new DateTimeImmutable('2026-12-12 20:00'),
        );

        $this->full = new TariffType('FULL', 'Plein tarif', [Channel::Online, Channel::BoxOffice], [User::ROLE_CUSTOMER]);
        $this->invitation = new TariffType('INVITATION', 'Invitation', [Channel::BoxOffice], [User::ROLE_ADMIN]);
        $this->customer = new User('nadia@example.com', 'Nadia', 'Amrani');
    }

    protected function priceFor(Zone $zone, int $amountInCents = 15000): Price
    {
        return $this->performance->setPrice($zone, $this->full, $amountInCents);
    }

    protected function inventoryFor(Seat $seat): PerformanceSeat
    {
        return new PerformanceSeat($this->performance, $seat, $this->orchestra);
    }

    protected function onlineOrder(string $createdAt = '2026-12-01 18:00', string $expiresAt = '2026-12-01 18:10'): Order
    {
        return new Order('SP-2026-000001', Channel::Online, $this->customer, null, new DateTimeImmutable($createdAt), new DateTimeImmutable($expiresAt));
    }
}
