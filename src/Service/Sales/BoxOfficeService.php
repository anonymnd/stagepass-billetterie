<?php

declare(strict_types=1);

namespace App\Service\Sales;

use App\Entity\Order;
use App\Entity\Performance;
use App\Entity\User;
use App\Enum\PaymentMethod;
use App\Exception\InvalidSelectionException;
use App\Repository\UserRepository;

/**
 * A sale at the counter (UC10): the same hold as online, paid immediately by the cashier.
 *
 * Both steps reuse the online services, so the box office and the website share one inventory and
 * the same rules (BR-01). A free order (invitations only) is settled as FREE.
 */
final class BoxOfficeService
{
    public function __construct(
        private readonly SeatHoldService $holds,
        private readonly CheckoutService $checkout,
        private readonly UserRepository $users,
    ) {
    }

    /**
     * @param array<int, string>      $seats         performanceSeatId => tariff code
     * @param list<StandingSelection> $standing
     * @param string|null             $customerEmail links the sale to an existing customer account, if given
     */
    public function sell(
        Performance $performance,
        User $cashier,
        array $seats,
        array $standing,
        PaymentMethod $method,
        ?string $customerEmail = null,
    ): Order {
        if (!\in_array($method, [PaymentMethod::Cash, PaymentMethod::CardTerminal], true)) {
            throw new InvalidSelectionException('Au guichet, le paiement se fait en espèces ou par terminal de paiement.');
        }

        $customer = null;
        if (null !== $customerEmail && '' !== trim($customerEmail)) {
            $customer = $this->users->findOneBy(['email' => mb_strtolower(trim($customerEmail))])
                ?? throw new InvalidSelectionException('Aucun compte client avec cette adresse e-mail.');
        }

        $order = $this->holds->hold(HoldRequest::boxOffice($performance, $cashier, $seats, $standing, $customer));

        return $this->checkout->pay($order, $cashier, 0 === $order->getTotalInCents() ? PaymentMethod::Free : $method);
    }
}
