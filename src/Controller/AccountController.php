<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Order;
use App\Entity\Ticket;
use App\Entity\User;
use App\Enum\TicketStatus;
use App\Exception\SaleRefusedException;
use App\Repository\OrderRepository;
use App\Security\Voter\OrderVoter;
use App\Service\Sales\CancellationPolicy;
use App\Service\Sales\RefundService;
use Psr\Clock\ClockInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Customer area (FR-62): orders, tickets, cancellation within the policy (FR-50).
 */
#[Route('/compte')]
#[IsGranted('ROLE_CUSTOMER')]
final class AccountController extends AbstractController
{
    #[Route('/commandes', name: 'app_account_orders', methods: ['GET'])]
    public function orders(OrderRepository $orders): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        return $this->render('account/orders.html.twig', ['orders' => $orders->findForCustomer($user)]);
    }

    #[Route('/commandes/{reference}', name: 'app_account_order', requirements: ['reference' => 'SP-\d{4}-[0-9A-Z]{6}'], methods: ['GET'])]
    #[IsGranted(OrderVoter::VIEW, 'order')]
    public function order(#[MapEntity(mapping: ['reference' => 'reference'])] Order $order, CancellationPolicy $policy, ClockInterface $clock): Response
    {
        $now = $clock->now();
        $cancellable = array_values(array_filter(
            $order->getTickets()->toArray(),
            static fn (Ticket $t): bool => TicketStatus::Valid === $t->getStatus() && $now <= $policy->deadlineFor($t),
        ));

        return $this->render('account/order.html.twig', [
            'order' => $order,
            'cancellable' => $cancellable,
            'deadline_hours' => CancellationPolicy::CUSTOMER_DEADLINE_HOURS,
        ]);
    }

    #[Route('/commandes/{reference}/annuler', name: 'app_account_order_cancel', requirements: ['reference' => 'SP-\d{4}-[0-9A-Z]{6}'], methods: ['POST'])]
    #[IsGranted(OrderVoter::VIEW, 'order')]
    public function cancel(#[MapEntity(mapping: ['reference' => 'reference'])] Order $order, Request $request, RefundService $refunds): Response
    {
        if (!$this->isCsrfTokenValid('cancel-'.$order->getReference(), $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton de sécurité invalide.');
        }

        $ids = array_map('intval', $request->request->all('tickets'));
        $tickets = array_values(array_filter($order->getTickets()->toArray(), static fn (Ticket $t): bool => \in_array($t->getId(), $ids, true)));

        /** @var User $user */
        $user = $this->getUser();

        try {
            $amount = $refunds->refund($order, $tickets, $user, 'Annulation par le client');
            $this->addFlash('success', \sprintf('Annulation confirmée. %s vous seront remboursés.', number_format($amount / 100, 2, ',', ' ').' MAD'));
        } catch (SaleRefusedException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('app_account_order', ['reference' => $order->getReference()]);
    }
}
