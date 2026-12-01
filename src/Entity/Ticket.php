<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\TicketStatus;
use App\Repository\TicketRepository;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use DomainException;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * The right to attend one performance, on one seat (or in a standing zone).
 * The price and tariff label are copies taken at sale time and never recalculated (BR-06).
 */
#[ORM\Entity(repositoryClass: TicketRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_ticket_code', columns: ['code'])]
class Ticket
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Order::class, inversedBy: 'tickets')]
    #[ORM\JoinColumn(name: 'order_id', nullable: false)]
    private Order $order;

    #[ORM\ManyToOne(targetEntity: Performance::class)]
    #[ORM\JoinColumn(nullable: false)]
    private Performance $performance;

    /** Null for a standing zone. */
    #[ORM\ManyToOne(targetEntity: PerformanceSeat::class)]
    #[ORM\JoinColumn(nullable: true)]
    private ?PerformanceSeat $performanceSeat;

    #[ORM\ManyToOne(targetEntity: Zone::class)]
    #[ORM\JoinColumn(nullable: false)]
    private Zone $zone;

    #[ORM\ManyToOne(targetEntity: TariffType::class)]
    #[ORM\JoinColumn(nullable: false)]
    private TariffType $tariffType;

    /** Random UUID v4 encoded in the QR code: not guessable, unlike a sequential id (FR-40). */
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $code;

    #[ORM\Column]
    private int $unitPriceInCents;

    #[ORM\Column(length: 100)]
    private string $tariffLabel;

    #[ORM\Column(length: 20, enumType: TicketStatus::class)]
    private TicketStatus $status = TicketStatus::Valid;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $scannedAt = null;

    public function __construct(Order $order, Price $price, ?PerformanceSeat $performanceSeat)
    {
        if (null !== $performanceSeat && $performanceSeat->getZone() !== $price->getZone()) {
            throw new DomainException('The seat and the price must belong to the same zone.');
        }
        if (null === $performanceSeat && !$price->getZone()->isStanding()) {
            throw new DomainException('A ticket in a seated zone needs a seat.');
        }

        $this->order = $order;
        $this->performance = $price->getPerformance();
        $this->performanceSeat = $performanceSeat;
        $this->zone = $price->getZone();
        $this->tariffType = $price->getTariffType();
        $this->code = Uuid::v4();
        $this->unitPriceInCents = $price->getAmountInCents();
        $this->tariffLabel = $price->getTariffType()->getLabel();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOrder(): Order
    {
        return $this->order;
    }

    public function getPerformance(): Performance
    {
        return $this->performance;
    }

    public function getPerformanceSeat(): ?PerformanceSeat
    {
        return $this->performanceSeat;
    }

    public function getZone(): Zone
    {
        return $this->zone;
    }

    public function getTariffType(): TariffType
    {
        return $this->tariffType;
    }

    public function getCode(): Uuid
    {
        return $this->code;
    }

    public function getUnitPriceInCents(): int
    {
        return $this->unitPriceInCents;
    }

    public function getTariffLabel(): string
    {
        return $this->tariffLabel;
    }

    public function getStatus(): TicketStatus
    {
        return $this->status;
    }

    public function getScannedAt(): ?DateTimeImmutable
    {
        return $this->scannedAt;
    }

    /**
     * Door control: a ticket is valid once (BR-14).
     */
    public function markUsed(DateTimeImmutable $now): void
    {
        if (TicketStatus::Valid !== $this->status) {
            throw new DomainException(\sprintf('Ticket is %s and cannot be used.', $this->status->value));
        }
        $this->status = TicketStatus::Used;
        $this->scannedAt = $now;
    }

    /**
     * A used ticket can never be refunded (BR-11).
     */
    public function markRefunded(): void
    {
        if (TicketStatus::Valid !== $this->status) {
            throw new DomainException(\sprintf('Ticket is %s and cannot be refunded.', $this->status->value));
        }
        $this->status = TicketStatus::Refunded;
    }

    /**
     * Cancels a ticket that cost nothing (invitation): nothing to refund, but the seat is freed.
     */
    public function cancelFree(): void
    {
        if (TicketStatus::Valid !== $this->status) {
            throw new DomainException(\sprintf('Ticket is %s and cannot be cancelled.', $this->status->value));
        }
        if (0 !== $this->unitPriceInCents) {
            throw new DomainException('A paid ticket is refunded, not cancelled.');
        }
        $this->status = TicketStatus::Cancelled;
    }

    /** Whether the ticket no longer gives access (refunded or cancelled). */
    public function isWithdrawn(): bool
    {
        return TicketStatus::Refunded === $this->status || TicketStatus::Cancelled === $this->status;
    }
}
