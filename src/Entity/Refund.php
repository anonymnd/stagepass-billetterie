<?php

declare(strict_types=1);

namespace App\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;

/**
 * A refund recorded against a payment: who, when, how much and why (FR-52, NFR-11).
 * Created only through Payment::refund() so the refundable balance is always checked.
 */
#[ORM\Entity]
class Refund
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Payment::class, inversedBy: 'refunds')]
    #[ORM\JoinColumn(nullable: false)]
    private Payment $payment;

    #[ORM\Column]
    private int $amountInCents;

    #[ORM\Column(length: 255)]
    private string $reason;

    /** Null when the system refunds automatically (cancelled performance). */
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true)]
    private ?User $createdBy;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    public function __construct(Payment $payment, int $amountInCents, string $reason, ?User $createdBy, DateTimeImmutable $createdAt)
    {
        if ($amountInCents <= 0) {
            throw new InvalidArgumentException('A refund amount must be positive.');
        }
        if ('' === trim($reason)) {
            throw new InvalidArgumentException('A refund needs a reason.');
        }

        $this->payment = $payment;
        $this->amountInCents = $amountInCents;
        $this->reason = $reason;
        $this->createdBy = $createdBy;
        $this->createdAt = $createdAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPayment(): Payment
    {
        return $this->payment;
    }

    public function getAmountInCents(): int
    {
        return $this->amountInCents;
    }

    public function getReason(): string
    {
        return $this->reason;
    }

    public function getCreatedBy(): ?User
    {
        return $this->createdBy;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
