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
use App\Service\Sales\StandingSelection;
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
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route('', name: 'app_performance', methods: ['GET'])]
    public function show(Performance $performance): Response
    {
        if (PerformanceStatus::Draft === $performance->getStatus()) {
            throw $this->createNotFoundException();
        }

        $now = $this->clock->now();

        return $this->render('performance/show.html.twig', [
            'performance' => $performance,
            'map' => $this->seatMaps->forPerformance($performance, $this->getUser() instanceof User ? $this->getUser() : null, Channel::Online),
            'on_sale' => $performance->isOnSale($now),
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
                $this->seatSelection($request),
                $this->standingSelection($performance, $request),
            ));
        } catch (SaleRefusedException $e) {
            $this->addFlash('error', $e->getMessage());

            return $this->redirectToRoute('app_performance', ['id' => $performance->getId()]);
        }

        return $this->redirectToRoute('app_checkout', ['reference' => $order->getReference()]);
    }

    /**
     * Form field seats[<performanceSeatId>] = <tariff code>.
     *
     * @return array<int, string>
     */
    private function seatSelection(Request $request): array
    {
        $selection = [];
        foreach ($request->request->all('seats') as $id => $tariffCode) {
            if (ctype_digit((string) $id) && \is_string($tariffCode) && '' !== $tariffCode) {
                $selection[(int) $id] = $tariffCode;
            }
        }

        return $selection;
    }

    /**
     * Form field standing[<zoneId>][<tariff code>] = <quantity>.
     *
     * @return list<StandingSelection>
     */
    private function standingSelection(Performance $performance, Request $request): array
    {
        $selection = [];
        foreach ($performance->getLayout()->getZones() as $zone) {
            if (!$zone->isStanding()) {
                continue;
            }
            $quantities = $request->request->all('standing')[(int) $zone->getId()] ?? [];
            foreach (\is_array($quantities) ? $quantities : [] as $tariffCode => $quantity) {
                $quantity = (int) $quantity;
                if ($quantity > 0) {
                    $selection[] = new StandingSelection($zone, (string) $tariffCode, $quantity);
                }
            }
        }

        return $selection;
    }
}
