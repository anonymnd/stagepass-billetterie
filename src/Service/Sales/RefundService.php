<?php

declare(strict_types=1);

namespace App\Service\Sales;

use App\Entity\Order;
use App\Entity\Payment;
use App\Entity\Ticket;
use App\Entity\User;
use App\Enum\PaymentMethod;
use App\Enum\PaymentStatus;
use App\Enum\TicketStatus;
use App\Exception\CancellationNotAllowedException;
use App\Exception\PaymentFailedException;
use App\Message\SyncOrderToSpreadsheet;
use App\Payment\PaymentGatewayInterface;
use App\Repository\PerformanceSeatRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Throwable;

/**
 * Cancels tickets of a paid order and refunds them (sequence "cancel an order and refund", FR-50 to FR-53).
 *
 * In one transaction: the policy decides, the provider refunds, tickets become REFUNDED, their seats are
 * AVAILABLE again for sale, and a Refund row records who, when, how much and why.
 */
final class RefundService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly PerformanceSeatRepository $seats,
        private readonly CancellationPolicy $policy,
        private readonly PaymentGatewayInterface $gateway,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
        private readonly MessageBusInterface $bus,
    ) {
    }

    /**
     * @param list<Ticket>|null $tickets  tickets to cancel; null means every valid ticket of the order
     * @param bool              $override administrator override of the 48 h deadline (FR-51)
     *
     * @return int amount refunded, in centimes
     */
    public function refund(Order $order, ?array $tickets, User $actor, string $reason, bool $override = false): int
    {
        if ('' === trim($reason)) {
            throw new InvalidArgumentException('A refund needs a reason.');
        }

        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();

        try {
            $this->entityManager->refresh($order, LockMode::PESSIMISTIC_WRITE);
            $tickets ??= array_values($order->getTickets()->filter(static fn (Ticket $t): bool => TicketStatus::Valid === $t->getStatus())->toArray());
            $now = $this->clock->now();
            $amount = $this->policy->refundableAmount($order, $tickets, $actor, $now, $override);

            if ($amount > 0) {
                $payment = $this->settledPayment($order);
                $this->refundThroughProvider($payment, $amount);
                $payment->refund($amount, $reason, $actor, $now);
            }

            $seatIds = [];
            foreach ($tickets as $ticket) {
                0 === $ticket->getUnitPriceInCents() ? $ticket->cancelFree() : $ticket->markRefunded();
                if (null !== $ticket->getPerformanceSeat()) {
                    $seatIds[] = (int) $ticket->getPerformanceSeat()->getId();
                }
            }
            foreach ($this->seats->lockByIds($seatIds) as $row) {
                $row->release(); // FR-53: the seat can be sold again
            }

            $order->refreshRefundStatus();
            $this->bus->dispatch(new SyncOrderToSpreadsheet((int) $order->getId()));
            $this->entityManager->flush();
            $connection->commit();
        } catch (Throwable $e) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
            throw $e;
        }

        $this->logger->info('Order refunded.', ['order' => $order->getReference(), 'amount' => $amount, 'tickets' => \count($tickets)]);

        return $amount;
    }

    private function settledPayment(Order $order): Payment
    {
        foreach ($order->getPayments() as $payment) {
            if (PaymentStatus::Succeeded === $payment->getStatus()) {
                return $payment;
            }
        }

        throw new CancellationNotAllowedException('Aucun paiement à rembourser pour cette commande.');
    }

    private function refundThroughProvider(Payment $payment, int $amount): void
    {
        // Cash and terminal payments are refunded at the counter; only online payments go back through the provider.
        if (PaymentMethod::CardSimulated !== $payment->getMethod()) {
            return;
        }

        $result = $this->gateway->refund((string) $payment->getProviderReference(), $amount);
        if (!$result->succeeded) {
            throw new PaymentFailedException((string) $result->failureReason);
        }
    }
}
