<?php

declare(strict_types=1);

namespace App\Payment;

use Symfony\Component\Uid\Uuid;

/**
 * Simulated provider (the subject asks for no real payment). Behaviour is driven by the token,
 * like the test cards of real providers, so the demo and the tests can trigger every outcome:
 *
 *  - "tok_declined"            the card is refused
 *  - "tok_insufficient_funds"  the card is refused for lack of funds
 *  - anything else             the payment succeeds
 */
final class SimulatedPaymentGateway implements PaymentGatewayInterface
{
    public const TOKEN_SUCCESS = 'tok_success';
    public const TOKEN_DECLINED = 'tok_declined';
    public const TOKEN_INSUFFICIENT_FUNDS = 'tok_insufficient_funds';

    public function charge(string $orderReference, int $amountInCents, string $paymentToken): PaymentResult
    {
        return match ($paymentToken) {
            self::TOKEN_DECLINED => PaymentResult::failure('Paiement refusé par la banque.'),
            self::TOKEN_INSUFFICIENT_FUNDS => PaymentResult::failure('Provision insuffisante.'),
            default => PaymentResult::success('SIM-CH-'.strtoupper(substr(Uuid::v4()->toBase58(), 0, 12))),
        };
    }

    public function refund(string $providerReference, int $amountInCents): PaymentResult
    {
        return PaymentResult::success('SIM-RF-'.strtoupper(substr(Uuid::v4()->toBase58(), 0, 12)));
    }
}
