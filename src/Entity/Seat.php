<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;

/**
 * A physical, numbered place in the venue. Its position (posX, posY) drives the seat map.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_seat_label', columns: ['venue_id', 'row_label', 'number'])]
class Seat
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Venue::class, inversedBy: 'seats')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Venue $venue;

    #[ORM\Column(length: 5)]
    private string $rowLabel;

    #[ORM\Column]
    private int $number;

    #[ORM\Column]
    private int $posX;

    #[ORM\Column]
    private int $posY;

    /** "accessible" is a reserved word in MySQL, hence the column name. */
    #[ORM\Column(name: 'is_accessible')]
    private bool $accessible;

    public function __construct(Venue $venue, string $rowLabel, int $number, int $posX, int $posY, bool $accessible = false)
    {
        $rowLabel = strtoupper(trim($rowLabel));
        if ('' === $rowLabel) {
            throw new InvalidArgumentException('A seat needs a row label.');
        }
        if ($number < 1) {
            throw new InvalidArgumentException('A seat number starts at 1.');
        }

        $this->venue = $venue;
        $this->rowLabel = $rowLabel;
        $this->number = $number;
        $this->posX = $posX;
        $this->posY = $posY;
        $this->accessible = $accessible;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getVenue(): Venue
    {
        return $this->venue;
    }

    public function getRowLabel(): string
    {
        return $this->rowLabel;
    }

    public function getNumber(): int
    {
        return $this->number;
    }

    /** Human label shown on tickets and the seat map, e.g. "C-14". */
    public function getLabel(): string
    {
        return $this->rowLabel.'-'.$this->number;
    }

    public function getPosX(): int
    {
        return $this->posX;
    }

    public function getPosY(): int
    {
        return $this->posY;
    }

    public function isAccessible(): bool
    {
        return $this->accessible;
    }

    public function __toString(): string
    {
        return $this->getLabel();
    }
}
