<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\PaymentMethod;
use App\Enum\PaymentStatus;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use DomainException;
use InvalidArgumentException;

/**
 * A payment attempt for an order. Online payments go through a simulated gateway (AD-04).
 */
#[ORM\Entity]
class Payment
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Order::class, inversedBy: 'payments')]
    #[ORM\JoinColumn(name: 'order_id', nullable: false)]
    private Order $order;

    #[ORM\Column(length: 20, enumType: PaymentMethod::class)]
    private PaymentMethod $method;

    #[ORM\Column]
    private int $amountInCents;

    #[ORM\Column(length: 20, enumType: PaymentStatus::class)]
    private PaymentStatus $status = PaymentStatus::Pending;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $providerReference = null;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $paidAt = null;

    /** @var Collection<int, Refund> */
    #[ORM\OneToMany(targetEntity: Refund::class, mappedBy: 'payment', cascade: ['persist'])]
    private Collection $refunds;

    public function __construct(Order $order, PaymentMethod $method, int $amountInCents)
    {
        if ($amountInCents < 0) {
            throw new InvalidArgumentException('A payment amount cannot be negative.');
        }

        $this->order = $order;
        $this->method = $method;
        $this->amountInCents = $amountInCents;
        $this->refunds = new ArrayCollection();
        $order->addPayment($this);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOrder(): Order
    {
        return $this->order;
    }

    public function getMethod(): PaymentMethod
    {
        return $this->method;
    }

    public function getAmountInCents(): int
    {
        return $this->amountInCents;
    }

    public function getStatus(): PaymentStatus
    {
        return $this->status;
    }

    public function getProviderReference(): ?string
    {
        return $this->providerReference;
    }

    public function getPaidAt(): ?DateTimeImmutable
    {
        return $this->paidAt;
    }

    public function succeed(string $providerReference, DateTimeImmutable $now): void
    {
        $this->assertPending();
        $this->status = PaymentStatus::Succeeded;
        $this->providerReference = $providerReference;
        $this->paidAt = $now;
    }

    public function fail(): void
    {
        $this->assertPending();
        $this->status = PaymentStatus::Failed;
    }

    /**
     * Records a refund. The total refunded can never exceed the amount paid (BR-12).
     */
    public function refund(int $amountInCents, string $reason, ?User $author, DateTimeImmutable $now): Refund
    {
        if (PaymentStatus::Succeeded !== $this->status) {
            throw new DomainException('Only a successful payment can be refunded.');
        }
        if ($amountInCents > $this->getRefundableInCents()) {
            throw new DomainException(\sprintf('Cannot refund %d: only %d left on this payment.', $amountInCents, $this->getRefundableInCents()));
        }

        $refund = new Refund($this, $amountInCents, $reason, $author, $now);
        $this->refunds->add($refund);

        return $refund;
    }

    /**
     * @return Collection<int, Refund>
     */
    public function getRefunds(): Collection
    {
        return $this->refunds;
    }

    public function getRefundedInCents(): int
    {
        return array_sum($this->refunds->map(static fn (Refund $r): int => $r->getAmountInCents())->toArray());
    }

    public function getRefundableInCents(): int
    {
        return $this->amountInCents - $this->getRefundedInCents();
    }

    private function assertPending(): void
    {
        if (PaymentStatus::Pending !== $this->status) {
            throw new DomainException('This payment is already settled.');
        }
    }
}
