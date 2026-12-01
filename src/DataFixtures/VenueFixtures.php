<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\Seat;
use App\Entity\Venue;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;

/**
 * The 400-seat venue and its two layouts (specification, appendix A):
 * Orchestra rows A-L (240), Balcony rows M-R (120), Boxes rows S-T (40).
 * "Concert" layout: rows A-D become a 150-place standing pit.
 */
final class VenueFixtures extends Fixture
{
    public const LAYOUT_SEATED = 'layout-seated';
    public const LAYOUT_CONCERT = 'layout-concert';

    private const SEATS_PER_ROW = 20;
    private const SEAT_SPACING = 28;
    private const ROW_SPACING = 30;

    public function load(ObjectManager $manager): void
    {
        $venue = new Venue('Théâtre StagePass', 'Technopark Souss Massa, Agadir');

        /** @var array<string, list<Seat>> $rows */
        $rows = [];
        $y = 0;
        foreach (range('A', 'T') as $row) {
            // Leave a visual gap between orchestra, balcony and boxes on the seat map.
            if ('M' === $row || 'S' === $row) {
                $y += self::ROW_SPACING;
            }
            for ($number = 1; $number <= self::SEATS_PER_ROW; ++$number) {
                $accessible = 'L' === $row && $number <= 4; // last orchestra row, wheelchair access
                $rows[$row][] = $venue->addSeat($row, $number, $number * self::SEAT_SPACING, $y, $accessible);
            }
            $y += self::ROW_SPACING;
        }

        $seated = $venue->addLayout('Tout assis', 'Configuration standard pour le théâtre et les conférences.');
        $this->fill($seated->addSeatedZone('Orchestre', '#2563EB'), $rows, range('A', 'L'));
        $this->fill($seated->addSeatedZone('Balcon', '#16A34A'), $rows, range('M', 'R'));
        $this->fill($seated->addSeatedZone('Loges', '#9333EA'), $rows, ['S', 'T']);

        $concert = $venue->addLayout('Concert avec fosse', 'Les rangs A à D laissent place à une fosse debout.');
        $concert->addStandingZone('Fosse', '#D97706', 150);
        $this->fill($concert->addSeatedZone('Orchestre', '#2563EB'), $rows, range('E', 'L'));
        $this->fill($concert->addSeatedZone('Balcon', '#16A34A'), $rows, range('M', 'R'));
        $this->fill($concert->addSeatedZone('Loges', '#9333EA'), $rows, ['S', 'T']);

        $manager->persist($venue);
        $manager->flush();

        $this->addReference(self::LAYOUT_SEATED, $seated);
        $this->addReference(self::LAYOUT_CONCERT, $concert);
    }

    /**
     * @param array<string, list<Seat>> $rows
     * @param list<string>              $rowLabels
     */
    private function fill(\App\Entity\Zone $zone, array $rows, array $rowLabels): void
    {
        foreach ($rowLabels as $label) {
            foreach ($rows[$label] as $seat) {
                $zone->addSeat($seat);
            }
        }
    }
}
