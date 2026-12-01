<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ZoneType;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use DomainException;
use InvalidArgumentException;

/**
 * A group of seats (or a standing area) sharing the same price level within a layout.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_zone_name', columns: ['layout_id', 'name'])]
class Zone
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: SeatingLayout::class, inversedBy: 'zones')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private SeatingLayout $layout;

    #[ORM\Column(length: 100)]
    private string $name;

    /** Hex colour used on the seat map, e.g. #2563EB. */
    #[ORM\Column(length: 7)]
    private string $color;

    #[ORM\Column(length: 20, enumType: ZoneType::class)]
    private ZoneType $type;

    #[ORM\Column(nullable: true)]
    private ?int $standingCapacity;

    /** @var Collection<int, Seat> */
    #[ORM\ManyToMany(targetEntity: Seat::class)]
    #[ORM\JoinTable(name: 'zone_seat')]
    private Collection $seats;

    public function __construct(SeatingLayout $layout, string $name, string $color, ZoneType $type, ?int $standingCapacity = null)
    {
        if (1 !== preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) {
            throw new InvalidArgumentException(\sprintf('"%s" is not a hex colour like #2563EB.', $color));
        }
        if (ZoneType::Standing === $type && (null === $standingCapacity || $standingCapacity < 1)) {
            throw new InvalidArgumentException('A standing zone needs a positive capacity.');
        }
        if (ZoneType::Seated === $type && null !== $standingCapacity) {
            throw new InvalidArgumentException('A seated zone has no standing capacity; its capacity is its seats.');
        }

        $this->layout = $layout;
        $this->name = $name;
        $this->color = strtoupper($color);
        $this->type = $type;
        $this->standingCapacity = $standingCapacity;
        $this->seats = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getLayout(): SeatingLayout
    {
        return $this->layout;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getColor(): string
    {
        return $this->color;
    }

    public function getType(): ZoneType
    {
        return $this->type;
    }

    public function isStanding(): bool
    {
        return ZoneType::Standing === $this->type;
    }

    public function addSeat(Seat $seat): void
    {
        if ($this->isStanding()) {
            throw new DomainException(\sprintf('Standing zone "%s" cannot contain numbered seats.', $this->name));
        }
        if ($seat->getVenue() !== $this->layout->getVenue()) {
            throw new DomainException('A zone can only contain seats of its own venue.');
        }
        if (!$this->seats->contains($seat)) {
            $this->seats->add($seat);
        }
    }

    /**
     * @return Collection<int, Seat>
     */
    public function getSeats(): Collection
    {
        return $this->seats;
    }

    public function getCapacity(): int
    {
        return $this->isStanding() ? (int) $this->standingCapacity : $this->seats->count();
    }

    public function __toString(): string
    {
        return $this->name;
    }
}
