<?php

declare(strict_types=1);

namespace App\Service\Sales;

use App\Entity\Order;
use App\Entity\Payment;
use App\Entity\User;
use App\Enum\Channel;
use App\Enum\OrderStatus;
use App\Enum\PaymentMethod;
use App\Exception\InvalidSelectionException;
use App\Exception\OrderAccessDeniedException;
use App\Exception\OrderExpiredException;
use App\Exception\PaymentFailedException;
use App\Message\SyncOrderToSpreadsheet;
use App\Payment\PaymentGatewayInterface;
use App\Repository\PerformanceSeatRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Throwable;

/**
 * Turns a held order into a paid one: seats SOLD, tickets valid (sequence "hold, pay and issue tickets").
 *
 * The order row is locked for the whole payment, so the expiry job and a double click on "Pay" cannot
 * run at the same time as the payment. A refused payment cancels the order and frees its seats at once
 * (answer to "Que devient une place dont le paiement n'aboutit pas ?").
 */
final class CheckoutService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly PerformanceSeatRepository $seats,
        private readonly PaymentGatewayInterface $gateway,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
        private readonly MessageBusInterface $bus,
    ) {
    }

    /**
     * @param string $paymentToken token from the online payment form; ignored for cash and card terminal
     *
     * @throws OrderExpiredException|PaymentFailedException|OrderAccessDeniedException|InvalidSelectionException
     */
    public function pay(Order $order, User $actor, PaymentMethod $method, string $paymentToken = ''): Order
    {
        $this->assertMethodFitsChannel($order, $method);

        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();

        try {
            $this->entityManager->refresh($order, LockMode::PESSIMISTIC_WRITE);
            $this->assertCanPay($order, $actor);
            $now = $this->clock->now();
            $heldSeats = $this->seats->lockHeldBy($order);

            if ($order->isExpiredAt($now)) {
                $this->release($order, $heldSeats);
                $order->expire();
                $this->entityManager->flush();
                $connection->commit();

                throw new OrderExpiredException();
            }

            $payment = new Payment($order, $method, $order->getTotalInCents());
            $result = $this->charge($order, $method, $paymentToken);

            if (!$result->succeeded) {
                $payment->fail();
                $this->release($order, $heldSeats);
                $order->cancel();
                $this->entityManager->flush();
                $connection->commit();

                throw new PaymentFailedException((string) $result->failureReason);
            }

            $payment->succeed((string) $result->providerReference, $now);
            $order->markPaid($now);
            foreach ($heldSeats as $row) {
                $row->sell($order);
            }
            // Same connection, same transaction: the sync message exists only if the sale is committed (AD-03).
            $this->bus->dispatch(new SyncOrderToSpreadsheet((int) $order->getId()));
            $this->entityManager->flush();
            $connection->commit();
        } catch (OrderExpiredException|PaymentFailedException $refusal) {
            throw $refusal; // already committed: the seats are released for good
        } catch (Throwable $e) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
            throw $e;
        }

        $this->logger->info('Order paid.', ['order' => $order->getReference(), 'amount' => $order->getTotalInCents()]);

        return $order;
    }

    private function assertMethodFitsChannel(Order $order, PaymentMethod $method): void
    {
        $allowed = match (true) {
            0 === $order->getTotalInCents() => [PaymentMethod::Free],
            Channel::Online === $order->getChannel() => [PaymentMethod::CardSimulated],
            default => [PaymentMethod::Cash, PaymentMethod::CardTerminal],
        };

        if (!\in_array($method, $allowed, true)) {
            throw new InvalidSelectionException('Ce moyen de paiement n\'est pas accepté pour cette commande.');
        }
    }

    private function assertCanPay(Order $order, User $actor): void
    {
        $owner = Channel::Online === $order->getChannel() ? $order->getCustomer() : $order->getSeller();
        if ($owner !== $actor) {
            throw new OrderAccessDeniedException();
        }
        if (OrderStatus::Pending !== $order->getStatus()) {
            throw new InvalidSelectionException(\sprintf('La commande %s n\'est plus en attente de paiement.', $order->getReference()));
        }
    }

    private function charge(Order $order, PaymentMethod $method, string $paymentToken): \App\Payment\PaymentResult
    {
        // Cash, card terminal and free invitations are settled at the counter, not through the gateway.
        if (PaymentMethod::CardSimulated !== $method) {
            return \App\Payment\PaymentResult::success(\sprintf('%s-%s', $method->value, $order->getReference()));
        }

        return $this->gateway->charge($order->getReference(), $order->getTotalInCents(), $paymentToken);
    }

    /**
     * @param list<\App\Entity\PerformanceSeat> $heldSeats
     */
    private function release(Order $order, array $heldSeats): void
    {
        foreach ($heldSeats as $row) {
            $row->release();
        }
        $this->logger->info('Seats released.', ['order' => $order->getReference(), 'seats' => \count($heldSeats)]);
    }
}
