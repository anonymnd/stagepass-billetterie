<?php

declare(strict_types=1);

namespace App\Payment;

/**
 * Port to a payment provider (AD-04). The application only depends on this interface;
 * a real provider (CMI, Stripe...) can replace the simulated adapter without touching business code.
 */
interface PaymentGatewayInterface
{
    /**
     * @param string $orderReference shown on the provider's side for reconciliation
     * @param string $paymentToken   opaque token produced by the payment form; never a card number
     */
    public function charge(string $orderReference, int $amountInCents, string $paymentToken): PaymentResult;

    public function refund(string $providerReference, int $amountInCents): PaymentResult;
}
