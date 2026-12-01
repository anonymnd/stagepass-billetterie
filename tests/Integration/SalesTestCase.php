<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Event;
use App\Entity\Performance;
use App\Entity\PerformanceSeat;
use App\Entity\TariffType;
use App\Entity\User;
use App\Entity\Venue;
use App\Entity\Zone;
use App\Enum\Channel;
use App\Enum\EventCategory;
use App\Service\PerformanceInventoryFactory;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Base class for tests that sell against the real database.
 *
 * Builds a small venue (2 rows x 5 seats + a 3-place standing pit) and one published performance
 * on 12 December 2026, sales open from 1 November. The test clock starts at 2026-12-01 18:00.
 * Each test runs in a transaction rolled back at the end (DAMA), unless the class opts out.
 */
abstract class SalesTestCase extends KernelTestCase
{
    protected EntityManagerInterface $em;
    protected MockClock $clock;
    protected Performance $performance;
    protected Zone $orchestra;
    protected Zone $pit;
    protected User $customer;
    protected User $otherCustomer;
    protected User $cashier;
    protected User $admin;

    /** @var array<string, PerformanceSeat> indexed by seat label, e.g. "A-1" */
    protected array $inventory = [];

    protected function setUp(): void
    {
        self::bootKernel();
        $container = self::getContainer();
        $this->em = $container->get(EntityManagerInterface::class);
        $this->clock = $container->get(MockClock::class);
        $this->clock->modify('2026-12-01 18:00:00');

        $this->seed();
    }

    private function seed(): void
    {
        $venue = new Venue('Salle test', 'Agadir');
        $seats = [];
        foreach (['A', 'B'] as $y => $row) {
            for ($n = 1; $n <= 5; ++$n) {
                $seats[] = $venue->addSeat($row, $n, $n * 30, $y * 30);
            }
        }
        $layout = $venue->addLayout('Test layout');
        $this->orchestra = $layout->addSeatedZone('Orchestre', '#2563EB');
        foreach ($seats as $seat) {
            $this->orchestra->addSeat($seat);
        }
        $this->pit = $layout->addStandingZone('Fosse', '#D97706', 3);

        $both = [Channel::Online, Channel::BoxOffice];
        $full = new TariffType('FULL', 'Plein tarif', $both, [User::ROLE_CUSTOMER]);
        $reduced = new TariffType('REDUCED', 'Tarif réduit', $both, [User::ROLE_CUSTOMER]);
        $group = new TariffType('GROUP', 'Groupe', [Channel::BoxOffice], [User::ROLE_CASHIER], 10);
        $invitation = new TariffType('INVITATION', 'Invitation', [Channel::BoxOffice], [User::ROLE_ADMIN]);

        $event = new Event('Concert test', EventCategory::Concert, 'Test.', 120);
        $this->performance = $event->schedule(
            $layout,
            new DateTimeImmutable('2026-12-12 20:30'),
            new DateTimeImmutable('2026-11-01 10:00'),
            new DateTimeImmutable('2026-12-12 20:00'),
        );
        foreach ([$this->orchestra, $this->pit] as $zone) {
            $this->performance->setPrice($zone, $full, 20000);
            $this->performance->setPrice($zone, $reduced, 15000);
            $this->performance->setPrice($zone, $group, 14000);
            $this->performance->setPrice($zone, $invitation, 0);
        }
        $this->performance->publish();

        $this->customer = new User('nadia@stagepass.test', 'Nadia', 'Amrani');
        $this->otherCustomer = new User('omar@stagepass.test', 'Omar', 'Tazi');
        $this->cashier = new User('guichet@stagepass.test', 'Rachid', 'Ouali');
        $this->cashier->setRoles([User::ROLE_CASHIER]);
        $this->admin = new User('admin@stagepass.test', 'Amina', 'Haddad');
        $this->admin->setRoles([User::ROLE_ADMIN]);

        foreach ([$venue, $full, $reduced, $group, $invitation, $event, $this->customer, $this->otherCustomer, $this->cashier, $this->admin] as $entity) {
            $this->em->persist($entity);
        }
        foreach ((new PerformanceInventoryFactory())->create($this->performance) as $row) {
            $this->em->persist($row);
            $this->inventory[$row->getSeat()->getLabel()] = $row;
        }
        $this->em->flush();
    }

    /**
     * @param list<string> $labels
     *
     * @return array<int, string> performanceSeatId => tariff code
     */
    protected function seats(array $labels, string $tariff = 'FULL'): array
    {
        $selection = [];
        foreach ($labels as $label) {
            $selection[(int) $this->inventory[$label]->getId()] = $tariff;
        }

        return $selection;
    }

    protected function reload(PerformanceSeat $row): PerformanceSeat
    {
        $this->em->refresh($row);

        return $row;
    }
}
