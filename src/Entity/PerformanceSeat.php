<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\SeatStatus;
use App\Repository\PerformanceSeatRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use DomainException;

/**
 * Seat inventory: one row per seat and per performance, created when the performance is published.
 *
 * All concurrency control happens on these rows: the application locks them (SELECT ... FOR UPDATE)
 * before holding or selling, the unique key guarantees one row per seat and performance (BR-01),
 * and the version column rejects lost updates as a second line of defence.
 */
#[ORM\Entity(repositoryClass: PerformanceSeatRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_performance_seat', columns: ['performance_id', 'seat_id'])]
#[ORM\Index(name: 'idx_performance_seat_status', columns: ['performance_id', 'status'])]
#[ORM\Index(name: 'idx_performance_seat_hold', columns: ['status', 'hold_expires_at'])]
class PerformanceSeat
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Performance::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Performance $performance;

    #[ORM\ManyToOne(targetEntity: Seat::class)]
    #[ORM\JoinColumn(nullable: false)]
    private Seat $seat;

    #[ORM\ManyToOne(targetEntity: Zone::class)]
    #[ORM\JoinColumn(nullable: false)]
    private Zone $zone;

    #[ORM\Column(length: 20, enumType: SeatStatus::class)]
    private SeatStatus $status = SeatStatus::Available;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $holdExpiresAt = null;

    /** The order currently holding or owning this seat. */
    #[ORM\ManyToOne(targetEntity: Order::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Order $order = null;

    #[ORM\Version]
    #[ORM\Column(type: Types::INTEGER)]
    private int $version = 1;

    public function __construct(Performance $performance, Seat $seat, Zone $zone)
    {
        $this->performance = $performance;
        $this->seat = $seat;
        $this->zone = $zone;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPerformance(): Performance
    {
        return $this->performance;
    }

    public function getSeat(): Seat
    {
        return $this->seat;
    }

    public function getZone(): Zone
    {
        return $this->zone;
    }

    public function getStatus(): SeatStatus
    {
        return $this->status;
    }

    public function getHoldExpiresAt(): ?DateTimeImmutable
    {
        return $this->holdExpiresAt;
    }

    public function getOrder(): ?Order
    {
        return $this->order;
    }

    /**
     * A seat can be taken when it is free, or when its previous hold has expired (BR-02).
     */
    public function isAvailableAt(DateTimeImmutable $now): bool
    {
        return SeatStatus::Available === $this->status
            || (SeatStatus::Held === $this->status && null !== $this->holdExpiresAt && $this->holdExpiresAt <= $now);
    }

    public function hold(Order $order, DateTimeImmutable $until, DateTimeImmutable $now): void
    {
        if (!$this->isAvailableAt($now)) {
            throw new DomainException(\sprintf('Seat %s is not available.', $this->seat->getLabel()));
        }
        if ($until <= $now) {
            throw new DomainException('A hold must end in the future.');
        }

        $this->status = SeatStatus::Held;
        $this->order = $order;
        $this->holdExpiresAt = $until;
    }

    public function sell(Order $order): void
    {
        if (SeatStatus::Held !== $this->status || $this->order !== $order) {
            throw new DomainException(\sprintf('Seat %s is not held by order %s.', $this->seat->getLabel(), $order->getReference()));
        }

        $this->status = SeatStatus::Sold;
        $this->holdExpiresAt = null;
    }

    /**
     * Frees the seat after an expired hold, a failed payment or a refund (BR-03, FR-53).
     */
    public function release(): void
    {
        if (SeatStatus::Blocked === $this->status) {
            throw new DomainException('A blocked seat is released by unblocking it.');
        }

        $this->status = SeatStatus::Available;
        $this->order = null;
        $this->holdExpiresAt = null;
    }

    public function block(): void
    {
        if (SeatStatus::Available !== $this->status) {
            throw new DomainException('Only an available seat can be blocked.');
        }
        $this->status = SeatStatus::Blocked;
    }

    public function unblock(): void
    {
        if (SeatStatus::Blocked !== $this->status) {
            throw new DomainException('This seat is not blocked.');
        }
        $this->status = SeatStatus::Available;
    }
}
