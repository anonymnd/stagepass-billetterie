<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Order;
use App\Entity\Ticket;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Enum\PaymentMethod;
use App\Exception\SaleRefusedException;
use App\Payment\SimulatedPaymentGateway;
use App\Security\Voter\OrderVoter;
use App\Service\Sales\CheckoutService;
use Psr\Clock\ClockInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Online checkout (UC05): review the held seats with a countdown, pay (simulated), see the confirmation.
 */
#[Route('/commande/{reference}', requirements: ['reference' => 'SP-\d{4}-[0-9A-Z]{6}'])]
#[IsGranted('ROLE_CUSTOMER')]
final class CheckoutController extends AbstractController
{
    /** Test tokens offered on the simulated payment form (labels shown to the buyer). */
    private const SIMULATED_OUTCOMES = [
        SimulatedPaymentGateway::TOKEN_SUCCESS => 'Paiement accepté',
        SimulatedPaymentGateway::TOKEN_DECLINED => 'Carte refusée',
        SimulatedPaymentGateway::TOKEN_INSUFFICIENT_FUNDS => 'Provision insuffisante',
    ];

    #[Route('/paiement', name: 'app_checkout', methods: ['GET'])]
    #[IsGranted(OrderVoter::VIEW, 'order')]
    public function checkout(#[MapEntity(mapping: ['reference' => 'reference'])] Order $order, ClockInterface $clock): Response
    {
        if ($order->getStatus()->isPaid()) {
            return $this->redirectToRoute('app_order_confirmation', ['reference' => $order->getReference()]);
        }
        if (OrderStatus::Pending !== $order->getStatus() || $order->isExpiredAt($clock->now())) {
            $this->addFlash('error', 'Cette réservation a expiré. Choisissez à nouveau vos places.');

            return $this->redirectToRoute('app_performance', ['id' => $this->performanceId($order)]);
        }

        return $this->render('checkout/payment.html.twig', [
            'order' => $order,
            'seconds_left' => max(0, ($order->getExpiresAt()?->getTimestamp() ?? 0) - $clock->now()->getTimestamp()),
            'outcomes' => self::SIMULATED_OUTCOMES,
        ]);
    }

    #[Route('/payer', name: 'app_checkout_pay', methods: ['POST'])]
    #[IsGranted(OrderVoter::PAY, 'order')]
    public function pay(#[MapEntity(mapping: ['reference' => 'reference'])] Order $order, Request $request, CheckoutService $checkout): Response
    {
        if (!$this->isCsrfTokenValid('pay-'.$order->getReference(), $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton de sécurité invalide.');
        }

        $token = $request->request->getString('payment_token');
        if (!\array_key_exists($token, self::SIMULATED_OUTCOMES)) {
            $token = SimulatedPaymentGateway::TOKEN_SUCCESS;
        }

        /** @var User $customer */
        $customer = $this->getUser();

        try {
            $checkout->pay($order, $customer, PaymentMethod::CardSimulated, $token);
        } catch (SaleRefusedException $e) {
            $this->addFlash('error', $e->getMessage());

            return $this->redirectToRoute('app_performance', ['id' => $this->performanceId($order)]);
        }

        $this->addFlash('success', 'Paiement accepté. Vos billets sont prêts.');

        return $this->redirectToRoute('app_order_confirmation', ['reference' => $order->getReference()]);
    }

    #[Route('/confirmation', name: 'app_order_confirmation', methods: ['GET'])]
    #[IsGranted(OrderVoter::VIEW, 'order')]
    public function confirmation(#[MapEntity(mapping: ['reference' => 'reference'])] Order $order): Response
    {
        if (!$order->getStatus()->isPaid() && OrderStatus::Refunded !== $order->getStatus()) {
            return $this->redirectToRoute('app_checkout', ['reference' => $order->getReference()]);
        }

        return $this->render('checkout/confirmation.html.twig', ['order' => $order]);
    }

    private function performanceId(Order $order): ?int
    {
        $ticket = $order->getTickets()->first();

        return $ticket instanceof Ticket ? $ticket->getPerformance()->getId() : null;
    }
}
