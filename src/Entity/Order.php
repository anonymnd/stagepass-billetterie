<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\Channel;
use App\Enum\OrderStatus;
use App\Enum\TicketStatus;
use App\Repository\OrderRepository;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use DomainException;

/**
 * A purchase by one buyer, online or at the box office, containing one or more tickets.
 * "order" is a reserved SQL word, hence the table name.
 */
#[ORM\Entity(repositoryClass: OrderRepository::class)]
#[ORM\Table(name: 'customer_order')]
#[ORM\UniqueConstraint(name: 'uniq_order_reference', columns: ['reference'])]
#[ORM\Index(name: 'idx_order_status_expires', columns: ['status', 'expires_at'])]
class Order
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Human-readable reference, e.g. SP-2026-000123 (FR-37). */
    #[ORM\Column(length: 20)]
    private string $reference;

    #[ORM\Column(length: 20, enumType: Channel::class)]
    private Channel $channel;

    #[ORM\Column(length: 20, enumType: OrderStatus::class)]
    private OrderStatus $status = OrderStatus::Pending;

    /** Null for an anonymous walk-in sale at the box office. */
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true)]
    private ?User $customer;

    /** The cashier who made a box-office sale. */
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true)]
    private ?User $seller;

    #[ORM\Column]
    private int $totalInCents = 0;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $expiresAt;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $paidAt = null;

    /** @var Collection<int, Ticket> */
    #[ORM\OneToMany(targetEntity: Ticket::class, mappedBy: 'order', cascade: ['persist'])]
    private Collection $tickets;

    /** @var Collection<int, Payment> */
    #[ORM\OneToMany(targetEntity: Payment::class, mappedBy: 'order', cascade: ['persist'])]
    private Collection $payments;

    public function __construct(
        string $reference,
        Channel $channel,
        ?User $customer,
        ?User $seller,
        DateTimeImmutable $createdAt,
        DateTimeImmutable $expiresAt,
    ) {
        if (Channel::BoxOffice === $channel && null === $seller) {
            throw new DomainException('A box-office order records the cashier who sold it.');
        }
        if (Channel::Online === $channel && null === $customer) {
            throw new DomainException('An online order belongs to a customer account.');
        }

        $this->reference = $reference;
        $this->channel = $channel;
        $this->customer = $customer;
        $this->seller = $seller;
        $this->createdAt = $createdAt;
        $this->expiresAt = $expiresAt;
        $this->tickets = new ArrayCollection();
        $this->payments = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getReference(): string
    {
        return $this->reference;
    }

    public function getChannel(): Channel
    {
        return $this->channel;
    }

    public function getStatus(): OrderStatus
    {
        return $this->status;
    }

    public function getCustomer(): ?User
    {
        return $this->customer;
    }

    public function getSeller(): ?User
    {
        return $this->seller;
    }

    public function getTotalInCents(): int
    {
        return $this->totalInCents;
    }

    public function getExpiresAt(): ?DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getPaidAt(): ?DateTimeImmutable
    {
        return $this->paidAt;
    }

    /**
     * Adds a ticket while the order is still pending. The price is copied from the Price (BR-06).
     */
    public function addTicket(Price $price, ?PerformanceSeat $performanceSeat): Ticket
    {
        $this->assertPending();

        $ticket = new Ticket($this, $price, $performanceSeat);
        $this->tickets->add($ticket);
        $this->totalInCents += $ticket->getUnitPriceInCents();

        return $ticket;
    }

    /**
     * @return Collection<int, Ticket>
     */
    public function getTickets(): Collection
    {
        return $this->tickets;
    }

    public function addPayment(Payment $payment): void
    {
        $this->payments->add($payment);
    }

    /**
     * @return Collection<int, Payment>
     */
    public function getPayments(): Collection
    {
        return $this->payments;
    }

    public function isExpiredAt(DateTimeImmutable $now): bool
    {
        return OrderStatus::Pending === $this->status && null !== $this->expiresAt && $this->expiresAt <= $now;
    }

    /**
     * Payment succeeded: the order is paid as long as its holds are still valid (BR-04).
     */
    public function markPaid(DateTimeImmutable $now): void
    {
        $this->assertPending();
        if ($this->isExpiredAt($now)) {
            throw new DomainException(\sprintf('Order %s expired before payment.', $this->reference));
        }
        if ($this->tickets->isEmpty()) {
            throw new DomainException('An order without tickets cannot be paid.');
        }

        $this->status = OrderStatus::Paid;
        $this->paidAt = $now;
        $this->expiresAt = null;
    }

    public function expire(): void
    {
        $this->assertPending();
        $this->status = OrderStatus::Expired;
    }

    /** Payment failed or the buyer abandoned the basket. */
    public function cancel(): void
    {
        $this->assertPending();
        $this->status = OrderStatus::Cancelled;
    }

    /**
     * Recomputes the status after tickets were refunded.
     */
    public function refreshRefundStatus(): void
    {
        if (!$this->status->isPaid()) {
            throw new DomainException('Only a paid order can be refunded.');
        }

        $refunded = $this->tickets->filter(static fn (Ticket $t): bool => TicketStatus::Refunded === $t->getStatus())->count();
        if (0 === $refunded) {
            return;
        }

        $this->status = $refunded === $this->tickets->count() ? OrderStatus::Refunded : OrderStatus::PartiallyRefunded;
    }

    private function assertPending(): void
    {
        if (OrderStatus::Pending !== $this->status) {
            throw new DomainException(\sprintf('Order %s is %s, not pending.', $this->reference, $this->status->value));
        }
    }
}
