<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Order;
use App\Security\Voter\OrderVoter;
use App\Service\Ticket\TicketRenderer;
use DomainException;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class TicketController extends AbstractController
{
    /**
     * FR-41: download the valid tickets of an order as a PDF.
     */
    #[Route('/commande/{reference}/billets.pdf', name: 'app_order_tickets', requirements: ['reference' => 'SP-\d{4}-[0-9A-Z]{6}'], methods: ['GET'])]
    #[IsGranted('ROLE_CUSTOMER')]
    #[IsGranted(OrderVoter::VIEW, 'order')]
    public function download(#[MapEntity(mapping: ['reference' => 'reference'])] Order $order, TicketRenderer $renderer): Response
    {
        if (!$order->getStatus()->isPaid()) {
            throw $this->createNotFoundException('Aucun billet à télécharger pour cette commande.');
        }

        try {
            $pdf = $renderer->renderOrder($order);
        } catch (DomainException) {
            throw $this->createNotFoundException('Aucun billet valable dans cette commande.');
        }

        return new Response($pdf, Response::HTTP_OK, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, \sprintf('billets-%s.pdf', $order->getReference())),
            // Tickets are personal: never cached by a shared proxy.
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
