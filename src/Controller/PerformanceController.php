<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Performance;
use App\Entity\User;
use App\Enum\Channel;
use App\Enum\PerformanceStatus;
use App\Exception\SaleRefusedException;
use App\Service\Sales\HoldRequest;
use App\Service\Sales\SeatHoldService;
use App\Service\Sales\SeatSelectionParser;
use App\Service\SeatMap\SeatMapProvider;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Public performance page with the seat map (FR-30), and the "reserve" action that holds the selection.
 */
#[Route('/representation/{id}', requirements: ['id' => '\d+'])]
final class PerformanceController extends AbstractController
{
    public function __construct(
        private readonly SeatMapProvider $seatMaps,
        private readonly SeatSelectionParser $selection,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route('', name: 'app_performance', methods: ['GET'])]
    public function show(Performance $performance): Response
    {
        if (PerformanceStatus::Draft === $performance->getStatus()) {
            throw $this->createNotFoundException();
        }

        $user = $this->getUser();

        return $this->render('performance/show.html.twig', [
            'performance' => $performance,
            'map' => $this->seatMaps->forPerformance($performance, $user instanceof User ? $user : null, Channel::Online),
            'on_sale' => $performance->isOnSale($this->clock->now()),
            'max_tickets' => SeatHoldService::MAX_ONLINE_TICKETS,
        ]);
    }

    #[Route('/reserver', name: 'app_performance_hold', methods: ['POST'])]
    #[IsGranted('ROLE_CUSTOMER')]
    public function hold(Performance $performance, Request $request, SeatHoldService $holds): Response
    {
        if (!$this->isCsrfTokenValid('hold-'.$performance->getId(), $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton de sécurité invalide.');
        }

        /** @var User $customer */
        $customer = $this->getUser();

        try {
            $order = $holds->hold(HoldRequest::online(
                $performance,
                $customer,
                $this->selection->seats($request),
                $this->selection->standing($performance, $request),
            ));
        } catch (SaleRefusedException $e) {
            $this->addFlash('error', $e->getMessage());

            return $this->redirectToRoute('app_performance', ['id' => $performance->getId()]);
        }

        return $this->redirectToRoute('app_checkout', ['reference' => $order->getReference()]);
    }
}
