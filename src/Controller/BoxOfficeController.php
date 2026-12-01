<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Performance;
use App\Entity\User;
use App\Enum\Channel;
use App\Enum\PaymentMethod;
use App\Exception\SaleRefusedException;
use App\Repository\PerformanceRepository;
use App\Service\Sales\BoxOfficeService;
use App\Service\Sales\SeatHoldService;
use App\Service\Sales\SeatSelectionParser;
use App\Service\SeatMap\SeatMapProvider;
use App\Service\Ticket\TicketValidator;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Box office (UC10, UC12): sell at the counter from the shared inventory, and check tickets at the door.
 */
#[Route('/guichet')]
#[IsGranted('ROLE_CASHIER')]
final class BoxOfficeController extends AbstractController
{
    #[Route('', name: 'app_box_office', methods: ['GET'])]
    public function index(PerformanceRepository $performances, ClockInterface $clock): Response
    {
        $now = $clock->now();

        return $this->render('box_office/index.html.twig', [
            'performances' => array_filter($performances->findUpcomingPublished($now->modify('-3 hours')), static fn (Performance $p): bool => $p->isOnSale($now)),
        ]);
    }

    #[Route('/representation/{id}', name: 'app_box_office_performance', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function performance(Performance $performance, SeatMapProvider $seatMaps, ClockInterface $clock): Response
    {
        /** @var User $cashier */
        $cashier = $this->getUser();

        return $this->render('box_office/performance.html.twig', [
            'performance' => $performance,
            'map' => $seatMaps->forPerformance($performance, $cashier, Channel::BoxOffice),
            'on_sale' => $performance->isOnSale($clock->now()),
            'max_tickets' => SeatHoldService::MAX_BOX_OFFICE_TICKETS,
        ]);
    }

    #[Route('/representation/{id}/vendre', name: 'app_box_office_sell', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function sell(Performance $performance, Request $request, BoxOfficeService $boxOffice, SeatSelectionParser $selection): Response
    {
        if (!$this->isCsrfTokenValid('sell-'.$performance->getId(), $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton de sécurité invalide.');
        }

        /** @var User $cashier */
        $cashier = $this->getUser();
        $method = PaymentMethod::tryFrom($request->request->getString('payment_method')) ?? PaymentMethod::Cash;

        try {
            $order = $boxOffice->sell(
                $performance,
                $cashier,
                $selection->seats($request),
                $selection->standing($performance, $request),
                $method,
                $request->request->getString('customer_email'),
            );
        } catch (SaleRefusedException $e) {
            $this->addFlash('error', $e->getMessage());

            return $this->redirectToRoute('app_box_office_performance', ['id' => $performance->getId()]);
        }

        $this->addFlash('success', \sprintf('Vente %s enregistrée : %d billet(s).', $order->getReference(), $order->getTickets()->count()));

        return $this->redirectToRoute('app_order_confirmation', ['reference' => $order->getReference()]);
    }

    /**
     * UC12: door control. The code is typed or read by a QR scanner acting as a keyboard.
     */
    #[Route('/controle', name: 'app_box_office_check', methods: ['GET', 'POST'])]
    public function check(Request $request, TicketValidator $validator): Response
    {
        $result = null;
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('check-ticket', $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException('Jeton de sécurité invalide.');
            }
            $result = $validator->validate($request->request->getString('code'));
        }

        return $this->render('box_office/check.html.twig', ['result' => $result]);
    }
}
