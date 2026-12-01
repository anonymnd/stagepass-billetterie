<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ZoneType;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use DomainException;

/**
 * A reusable configuration of the venue: which zones exist and which seats they contain.
 * Several performances can use the same layout (FR-05).
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_layout_name', columns: ['venue_id', 'name'])]
class SeatingLayout
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Venue::class, inversedBy: 'layouts')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Venue $venue;

    #[ORM\Column(length: 100)]
    private string $name;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description;

    /** @var Collection<int, Zone> */
    #[ORM\OneToMany(targetEntity: Zone::class, mappedBy: 'layout', cascade: ['persist'], orphanRemoval: true)]
    private Collection $zones;

    public function __construct(Venue $venue, string $name, ?string $description = null)
    {
        $this->venue = $venue;
        $this->name = $name;
        $this->description = $description;
        $this->zones = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getVenue(): Venue
    {
        return $this->venue;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function addSeatedZone(string $name, string $color): Zone
    {
        $zone = new Zone($this, $name, $color, ZoneType::Seated);
        $this->zones->add($zone);

        return $zone;
    }

    public function addStandingZone(string $name, string $color, int $capacity): Zone
    {
        $zone = new Zone($this, $name, $color, ZoneType::Standing, $capacity);
        $this->zones->add($zone);

        return $zone;
    }

    /**
     * @return Collection<int, Zone>
     */
    public function getZones(): Collection
    {
        return $this->zones;
    }

    /**
     * Total places offered by this layout: seats of seated zones plus standing capacities.
     */
    public function getCapacity(): int
    {
        $capacity = 0;
        foreach ($this->zones as $zone) {
            $capacity += $zone->getCapacity();
        }

        return $capacity;
    }

    /**
     * Throws if a seat is assigned to two zones of this layout: its price would be ambiguous.
     */
    public function assertSeatsAreNotShared(): void
    {
        $owner = [];
        foreach ($this->zones as $zone) {
            foreach ($zone->getSeats() as $seat) {
                $key = spl_object_id($seat);
                if (isset($owner[$key])) {
                    throw new DomainException(\sprintf('Seat %s belongs to both "%s" and "%s".', $seat->getLabel(), $owner[$key], $zone->getName()));
                }
                $owner[$key] = $zone->getName();
            }
        }
    }

    public function __toString(): string
    {
        return $this->name;
    }
}
