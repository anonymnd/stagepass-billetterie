<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\VenueRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * The physical hall. Seats belong to the venue; layouts group them into zones.
 */
#[ORM\Entity(repositoryClass: VenueRepository::class)]
class Venue
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 150)]
    private string $name;

    #[ORM\Column(length: 255)]
    private string $address;

    /** @var Collection<int, Seat> */
    #[ORM\OneToMany(targetEntity: Seat::class, mappedBy: 'venue', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['rowLabel' => 'ASC', 'number' => 'ASC'])]
    private Collection $seats;

    /** @var Collection<int, SeatingLayout> */
    #[ORM\OneToMany(targetEntity: SeatingLayout::class, mappedBy: 'venue', cascade: ['persist'], orphanRemoval: true)]
    private Collection $layouts;

    public function __construct(string $name, string $address)
    {
        $this->name = $name;
        $this->address = $address;
        $this->seats = new ArrayCollection();
        $this->layouts = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getAddress(): string
    {
        return $this->address;
    }

    public function rename(string $name, string $address): void
    {
        $this->name = $name;
        $this->address = $address;
    }

    /**
     * Creates a seat in this venue. Seats are only created through the venue so they always belong to it.
     */
    public function addSeat(string $rowLabel, int $number, int $posX, int $posY, bool $accessible = false): Seat
    {
        $seat = new Seat($this, $rowLabel, $number, $posX, $posY, $accessible);
        $this->seats->add($seat);

        return $seat;
    }

    /**
     * @return Collection<int, Seat>
     */
    public function getSeats(): Collection
    {
        return $this->seats;
    }

    /**
     * Capacity is derived from the seats, so it can never disagree with them.
     */
    public function getCapacity(): int
    {
        return $this->seats->count();
    }

    public function addLayout(string $name, ?string $description = null): SeatingLayout
    {
        $layout = new SeatingLayout($this, $name, $description);
        $this->layouts->add($layout);

        return $layout;
    }

    /**
     * @return Collection<int, SeatingLayout>
     */
    public function getLayouts(): Collection
    {
        return $this->layouts;
    }

    public function __toString(): string
    {
        return $this->name;
    }
}
