<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;

/**
 * The price of one tariff in one zone for one performance (FR-21).
 * Amounts are stored as integer centimes (MAD) to avoid floating-point rounding.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_price', columns: ['performance_id', 'zone_id', 'tariff_type_id'])]
class Price
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Performance::class, inversedBy: 'prices')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Performance $performance;

    #[ORM\ManyToOne(targetEntity: Zone::class)]
    #[ORM\JoinColumn(nullable: false)]
    private Zone $zone;

    #[ORM\ManyToOne(targetEntity: TariffType::class)]
    #[ORM\JoinColumn(nullable: false)]
    private TariffType $tariffType;

    #[ORM\Column]
    private int $amountInCents;

    public function __construct(Performance $performance, Zone $zone, TariffType $tariffType, int $amountInCents)
    {
        $this->performance = $performance;
        $this->zone = $zone;
        $this->tariffType = $tariffType;
        $this->changeAmount($amountInCents);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPerformance(): Performance
    {
        return $this->performance;
    }

    public function getZone(): Zone
    {
        return $this->zone;
    }

    public function getTariffType(): TariffType
    {
        return $this->tariffType;
    }

    public function getAmountInCents(): int
    {
        return $this->amountInCents;
    }

    /**
     * Changing a price never affects tickets already sold: they keep their own copy (BR-06, FR-23).
     */
    public function changeAmount(int $amountInCents): void
    {
        if ($amountInCents < 0) {
            throw new InvalidArgumentException('A price cannot be negative.');
        }
        $this->amountInCents = $amountInCents;
    }
}
