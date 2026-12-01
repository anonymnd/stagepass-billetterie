<?php

declare(strict_types=1);

namespace App\Service\Sales;

use App\Entity\Order;
use App\Entity\PerformanceSeat;
use App\Entity\Price;
use App\Entity\TariffType;
use App\Entity\Zone;
use App\Enum\Channel;
use App\Exception\InvalidSelectionException;
use App\Exception\SalesClosedException;
use App\Exception\SeatsBusyException;
use App\Exception\SeatUnavailableException;
use App\Repository\PerformanceSeatRepository;
use App\Repository\TariffTypeRepository;
use App\Repository\TicketRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Exception\DeadlockException;
use Doctrine\DBAL\Exception\LockWaitTimeoutException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Throwable;

/**
 * Holds seats for a buyer: the heart of BR-01 / BR-02 (a seat is sold once, even under concurrent requests).
 *
 * Everything happens in one transaction. The requested inventory rows are locked with SELECT ... FOR UPDATE,
 * so a second buyer asking for the same seat waits for the first transaction, then sees the seat as HELD and
 * gets a SeatUnavailableException. Either every requested seat is held, or none is.
 *
 * Every rule is checked before anything is modified, so a refusal leaves the unit of work clean.
 */
final class SeatHoldService
{
    /** FR-35: an online order holds at most 10 tickets. */
    public const MAX_ONLINE_TICKETS = 10;
    public const MAX_BOX_OFFICE_TICKETS = 100;

    private const ATTEMPTS = 2;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly PerformanceSeatRepository $seats,
        private readonly TicketRepository $tickets,
        private readonly TariffTypeRepository $tariffTypes,
        private readonly TariffPolicy $tariffPolicy,
        private readonly OrderReferenceGenerator $references,
        private readonly ClockInterface $clock,
        #[Autowire('%app.hold_ttl.online%')]
        private readonly int $onlineHoldSeconds,
        #[Autowire('%app.hold_ttl.box_office%')]
        private readonly int $boxOfficeHoldSeconds,
    ) {
    }

    /**
     * @throws SalesClosedException|SeatUnavailableException|SeatsBusyException|InvalidSelectionException
     */
    public function hold(HoldRequest $request): Order
    {
        for ($attempt = 1;; ++$attempt) {
            try {
                return $this->holdInTransaction($request);
            } catch (LockWaitTimeoutException|DeadlockException $e) {
                // The specification says: retry once, then report (sequence "two buyers, one seat").
                if ($attempt >= self::ATTEMPTS) {
                    throw new SeatsBusyException($e);
                }
            }
        }
    }

    private function holdInTransaction(HoldRequest $request): Order
    {
        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();

        try {
            $order = $this->doHold($request);
            $connection->commit();

            return $order;
        } catch (Throwable $e) {
            $connection->rollBack();
            throw $e;
        }
    }

    private function doHold(HoldRequest $request): Order
    {
        $now = $this->clock->now();
        $performance = $request->performance;

        // 1. Checks that need no lock.
        if (!$performance->isOnSale($now)) {
            throw new SalesClosedException();
        }
        $this->assertQuantity($request);
        $tariffs = $this->resolveTariffs($request);

        // 2. Lock, then check availability. Nothing has been modified yet.
        $rows = $this->lockAvailableSeats($request, $now);
        if ([] !== $request->standing) {
            // Standing zones have no rows to lock: lock the performance row to serialise capacity checks (BR-05).
            $this->entityManager->lock($performance, LockMode::PESSIMISTIC_WRITE);
            foreach ($request->standing as $selection) {
                $this->assertStandingCapacity($selection, $request, $now);
            }
        }
        $prices = $this->resolvePrices($request, $rows, $tariffs);

        // 3. Every rule passed: modify.
        $order = new Order(
            $this->references->generate(),
            $request->channel,
            $request->customer,
            Channel::BoxOffice === $request->channel ? $request->actor : null,
            $now,
            $now->modify(\sprintf('+%d seconds', $this->holdSeconds($request->channel))),
        );
        $holdUntil = $order->getExpiresAt() ?? $now;

        foreach ($rows as $row) {
            if (null !== $row->getOrder()) {
                $row->release(); // expired hold of another order: free it before taking it over
            }
            $row->hold($order, $holdUntil, $now);
            $order->addTicket($prices['seat'][(int) $row->getId()], $row);
        }
        foreach ($request->standing as $i => $selection) {
            for ($n = 0; $n < $selection->quantity; ++$n) {
                $order->addTicket($prices['standing'][$i], null);
            }
        }

        $this->entityManager->persist($order);
        $this->entityManager->flush();

        return $order;
    }

    private function assertQuantity(HoldRequest $request): void
    {
        $max = Channel::Online === $request->channel ? self::MAX_ONLINE_TICKETS : self::MAX_BOX_OFFICE_TICKETS;
        if ($request->ticketCount() > $max) {
            throw new InvalidSelectionException(\sprintf('Une commande contient au plus %d billets.', $max));
        }
    }

    /**
     * Loads every tariff of the request once and checks who may use it, where, and for how many (BR-08, BR-09).
     *
     * @return array<string, TariffType> indexed by code
     */
    private function resolveTariffs(HoldRequest $request): array
    {
        $quantities = array_count_values(array_values($request->seats));
        foreach ($request->standing as $selection) {
            $quantities[$selection->tariffCode] = ($quantities[$selection->tariffCode] ?? 0) + $selection->quantity;
        }

        $tariffs = [];
        foreach ($quantities as $code => $quantity) {
            $tariff = $this->tariffTypes->findOneBy(['code' => (string) $code])
                ?? throw new InvalidSelectionException(\sprintf('Tarif inconnu : %s.', $code));
            $this->tariffPolicy->assertAllowed($tariff, $request->channel, $request->actor, $quantity);
            $tariffs[(string) $code] = $tariff;
        }

        return $tariffs;
    }

    /**
     * @return list<PerformanceSeat>
     */
    private function lockAvailableSeats(HoldRequest $request, DateTimeImmutable $now): array
    {
        $ids = array_map('intval', array_keys($request->seats));
        $rows = $this->seats->lockForHold($request->performance, $ids);

        if (\count($rows) !== \count($ids)) {
            throw new InvalidSelectionException('Une des places demandées n\'existe pas pour cette représentation.');
        }

        // The lock read the current database row; refresh in case the entity was already in memory with stale data.
        foreach ($rows as $row) {
            $this->entityManager->refresh($row);
        }

        $taken = array_values(array_map(
            static fn (PerformanceSeat $row): string => $row->getSeat()->getLabel(),
            array_filter($rows, static fn (PerformanceSeat $row): bool => !$row->isAvailableAt($now)),
        ));
        if ([] !== $taken) {
            throw new SeatUnavailableException($taken);
        }

        return $rows;
    }

    private function assertStandingCapacity(StandingSelection $selection, HoldRequest $request, DateTimeImmutable $now): void
    {
        $taken = $this->tickets->countTakenInZone($request->performance, $selection->zone, $now);
        $left = $selection->zone->getCapacity() - $taken;

        if ($selection->quantity > $left) {
            throw new SeatUnavailableException([\sprintf('%s (%d place(s) restante(s))', $selection->zone->getName(), max(0, $left))]);
        }
    }

    /**
     * @param list<PerformanceSeat>     $rows
     * @param array<string, TariffType> $tariffs
     *
     * @return array{seat: array<int, Price>, standing: array<int, Price>}
     */
    private function resolvePrices(HoldRequest $request, array $rows, array $tariffs): array
    {
        $prices = ['seat' => [], 'standing' => []];
        foreach ($rows as $row) {
            $id = (int) $row->getId();
            $prices['seat'][$id] = $this->priceFor($row->getZone(), $tariffs[$request->seats[$id]], $request);
        }
        foreach ($request->standing as $i => $selection) {
            $prices['standing'][$i] = $this->priceFor($selection->zone, $tariffs[$selection->tariffCode], $request);
        }

        return $prices;
    }

    private function priceFor(Zone $zone, TariffType $tariff, HoldRequest $request): Price
    {
        return $request->performance->findPrice($zone, $tariff)
            ?? throw new InvalidSelectionException(\sprintf('Le tarif « %s » n\'existe pas en zone « %s ».', $tariff->getLabel(), $zone->getName()));
    }

    private function holdSeconds(Channel $channel): int
    {
        return Channel::Online === $channel ? $this->onlineHoldSeconds : $this->boxOfficeHoldSeconds;
    }
}
