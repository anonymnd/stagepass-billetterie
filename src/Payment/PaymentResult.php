<?php

declare(strict_types=1);

namespace App\Payment;

final readonly class PaymentResult
{
    private function __construct(
        public bool $succeeded,
        public ?string $providerReference,
        public ?string $failureReason,
    ) {
    }

    public static function success(string $providerReference): self
    {
        return new self(true, $providerReference, null);
    }

    public static function failure(string $reason): self
    {
        return new self(false, null, $reason);
    }
}
