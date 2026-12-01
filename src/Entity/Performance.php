<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\PerformanceStatus;
use App\Repository\PerformanceRepository;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use DomainException;
use InvalidArgumentException;

/**
 * One dated occurrence of an event, with its own layout, prices and seat inventory.
 */
#[ORM\Entity(repositoryClass: PerformanceRepository::class)]
#[ORM\Index(name: 'idx_performance_starts_at', columns: ['starts_at'])]
class Performance
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Event::class, inversedBy: 'performances')]
    #[ORM\JoinColumn(nullable: false)]
    private Event $event;

    #[ORM\ManyToOne(targetEntity: SeatingLayout::class)]
    #[ORM\JoinColumn(nullable: false)]
    private SeatingLayout $layout;

    #[ORM\Column]
    private DateTimeImmutable $startsAt;

    #[ORM\Column]
    private DateTimeImmutable $salesOpenAt;

    #[ORM\Column]
    private DateTimeImmutable $salesCloseAt;

    #[ORM\Column(length: 20, enumType: PerformanceStatus::class)]
    private PerformanceStatus $status = PerformanceStatus::Draft;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $cancellationReason = null;

    /** @var Collection<int, Price> */
    #[ORM\OneToMany(targetEntity: Price::class, mappedBy: 'performance', cascade: ['persist'], orphanRemoval: true)]
    private Collection $prices;

    public function __construct(
        Event $event,
        SeatingLayout $layout,
        DateTimeImmutable $startsAt,
        DateTimeImmutable $salesOpenAt,
        DateTimeImmutable $salesCloseAt,
    ) {
        if ($salesOpenAt >= $salesCloseAt) {
            throw new InvalidArgumentException('Sales must open before they close.');
        }
        if ($salesCloseAt > $startsAt) {
            throw new InvalidArgumentException('Sales cannot close after the performance starts.');
        }

        $this->event = $event;
        $this->layout = $layout;
        $this->startsAt = $startsAt;
        $this->salesOpenAt = $salesOpenAt;
        $this->salesCloseAt = $salesCloseAt;
        $this->prices = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEvent(): Event
    {
        return $this->event;
    }

    public function getLayout(): SeatingLayout
    {
        return $this->layout;
    }

    public function getStartsAt(): DateTimeImmutable
    {
        return $this->startsAt;
    }

    public function getSalesOpenAt(): DateTimeImmutable
    {
        return $this->salesOpenAt;
    }

    public function getSalesCloseAt(): DateTimeImmutable
    {
        return $this->salesCloseAt;
    }

    public function getStatus(): PerformanceStatus
    {
        return $this->status;
    }

    public function getCancellationReason(): ?string
    {
        return $this->cancellationReason;
    }

    public function setPrice(Zone $zone, TariffType $tariffType, int $amountInCents): Price
    {
        if ($zone->getLayout() !== $this->layout) {
            throw new DomainException(\sprintf('Zone "%s" is not part of the layout used by this performance.', $zone->getName()));
        }

        $existing = $this->findPrice($zone, $tariffType);
        if (null !== $existing) {
            $existing->changeAmount($amountInCents);

            return $existing;
        }

        $price = new Price($this, $zone, $tariffType, $amountInCents);
        $this->prices->add($price);

        return $price;
    }

    public function findPrice(Zone $zone, TariffType $tariffType): ?Price
    {
        foreach ($this->prices as $price) {
            if ($price->getZone() === $zone && $price->getTariffType() === $tariffType) {
                return $price;
            }
        }

        return null;
    }

    /**
     * @return Collection<int, Price>
     */
    public function getPrices(): Collection
    {
        return $this->prices;
    }

    /**
     * Opens the performance for sale. Every zone needs at least one price (BR-15).
     */
    public function publish(): void
    {
        if (PerformanceStatus::Draft !== $this->status) {
            throw new DomainException('Only a draft performance can be published.');
        }

        foreach ($this->layout->getZones() as $zone) {
            $priced = $this->prices->exists(static fn (int $key, Price $price): bool => $price->getZone() === $zone);
            if (!$priced) {
                throw new DomainException(\sprintf('Zone "%s" has no price yet.', $zone->getName()));
            }
        }

        $this->status = PerformanceStatus::OnSale;
    }

    /**
     * Cancels the performance. Refunds are triggered by the application layer (BR-13).
     */
    public function cancel(string $reason): void
    {
        if ($this->status->isFinal()) {
            throw new DomainException(\sprintf('A performance in status %s cannot be cancelled.', $this->status->value));
        }
        if ('' === trim($reason)) {
            throw new InvalidArgumentException('A cancellation needs a reason.');
        }

        $this->status = PerformanceStatus::Cancelled;
        $this->cancellationReason = $reason;
    }

    /**
     * Marks the performance as played. Called by the scheduler once it has ended.
     */
    public function complete(DateTimeImmutable $now): void
    {
        if (PerformanceStatus::Draft === $this->status || $this->status->isFinal()) {
            throw new DomainException(\sprintf('A performance in status %s cannot be completed.', $this->status->value));
        }
        if ($now < $this->getEndsAt()) {
            throw new DomainException('A performance cannot be completed before it ends.');
        }

        $this->status = PerformanceStatus::Done;
    }

    public function getEndsAt(): DateTimeImmutable
    {
        return $this->startsAt->modify(\sprintf('+%d minutes', $this->event->getDurationMinutes()));
    }

    /**
     * Whether tickets can be sold at the given instant (BR-07).
     */
    public function isOnSale(DateTimeImmutable $now): bool
    {
        // SOLD_OUT still counts as open: a refund or an expired hold can free a seat during the window.
        $statusAllowsSales = PerformanceStatus::OnSale === $this->status || PerformanceStatus::SoldOut === $this->status;

        // Opening is inclusive, closing exclusive: at salesCloseAt the box office stops selling.
        return $statusAllowsSales && $now >= $this->salesOpenAt && $now < $this->salesCloseAt;
    }

    public function __toString(): string
    {
        return $this->event->getTitle().' — '.$this->startsAt->format('d/m/Y H:i');
    }
}
