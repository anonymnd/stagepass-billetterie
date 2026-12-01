<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\Event;
use App\Entity\Performance;
use App\Entity\SeatingLayout;
use App\Entity\TariffType;
use App\Enum\EventCategory;
use App\Service\PerformanceInventoryFactory;
use DateTimeImmutable;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;

/**
 * Six events and twelve performances, dated relative to today so the demo always shows
 * past, current and upcoming shows (one draft, one to be cancelled by the sales fixtures).
 */
final class ProgrammeFixtures extends Fixture implements DependentFixtureInterface
{
    public const PERFORMANCE_PREFIX = 'performance-';
    public const PERFORMANCE_COUNT = 12;
    public const CANCELLED_INDEX = 9;

    /**
     * Prices in centimes per zone name: [full, reduced, group, invitation].
     *
     * @var array<string, array{int, int, int, int}>
     */
    private const PRICES = [
        'Orchestre' => [20000, 15000, 14000, 0],
        'Balcon' => [15000, 11000, 10000, 0],
        'Loges' => [30000, 25000, 23000, 0],
        'Fosse' => [12000, 9000, 8000, 0],
    ];

    public function __construct(private readonly PerformanceInventoryFactory $inventoryFactory)
    {
    }

    public function load(ObjectManager $manager): void
    {
        $seated = $this->getReference(VenueFixtures::LAYOUT_SEATED, SeatingLayout::class);
        $concert = $this->getReference(VenueFixtures::LAYOUT_CONCERT, SeatingLayout::class);
        $tariffs = [
            $this->getReference(TariffFixtures::FULL, TariffType::class),
            $this->getReference(TariffFixtures::REDUCED, TariffType::class),
            $this->getReference(TariffFixtures::GROUP, TariffType::class),
            $this->getReference(TariffFixtures::INVITATION, TariffType::class),
        ];

        $today = new DateTimeImmutable('today');

        // [title, category, description, minutes, layout, list of day offsets from today]
        $programme = [
            ['Nuit Gnaoua', EventCategory::Concert, 'Les maâlems d\'Essaouira rencontrent la scène jazz d\'Agadir.', 120, $concert, [-20, 6, 7]],
            ['Ahidous & Electro', EventCategory::Concert, 'Rencontre entre chants amazighs et musique électronique.', 100, $concert, [-5, 21]],
            ['Le Malade imaginaire', EventCategory::Theatre, 'Molière revisité en darija par la troupe Masrah Souss.', 110, $seated, [-12, 3, 4]],
            ['Hlayqia', EventCategory::Theatre, 'Le conte populaire de la place Jemaa el-Fna porté sur scène.', 90, $seated, [14]],
            ['IA et emploi au Maroc', EventCategory::Conference, 'Table ronde avec des acteurs du Technopark Souss Massa.', 90, $seated, [10, 35]],
            ['Économie bleue', EventCategory::Conference, 'Pêche durable et innovation sur la côte atlantique.', 75, $seated, [28]],
        ];

        $index = 0;
        foreach ($programme as [$title, $category, $description, $minutes, $layout, $offsets]) {
            $event = new Event($title, $category, $description, $minutes);
            $manager->persist($event);

            foreach ($offsets as $offset) {
                $startsAt = $today->modify(\sprintf('%+d days 20:30', $offset));
                $performance = $event->schedule($layout, $startsAt, $startsAt->modify('-45 days 10:00'), $startsAt->modify('-30 minutes'));
                $this->price($performance, $tariffs);

                $isLastScheduled = 11 === $index; // the furthest show stays in draft
                if (!$isLastScheduled) {
                    $performance->publish();
                    foreach ($this->inventoryFactory->create($performance) as $row) {
                        $manager->persist($row);
                    }
                }

                $this->addReference(self::PERFORMANCE_PREFIX.$index, $performance);
                ++$index;
            }
        }

        $manager->flush();
    }

    /**
     * @param array{TariffType, TariffType, TariffType, TariffType} $tariffs
     */
    private function price(Performance $performance, array $tariffs): void
    {
        foreach ($performance->getLayout()->getZones() as $zone) {
            foreach (self::PRICES[$zone->getName()] as $i => $amount) {
                $performance->setPrice($zone, $tariffs[$i], $amount);
            }
        }
    }

    public function getDependencies(): array
    {
        return [VenueFixtures::class, TariffFixtures::class];
    }
}
