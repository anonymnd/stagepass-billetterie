<?php

declare(strict_types=1);

namespace App\Service\Statistics;

use App\Entity\Performance;
use App\Entity\Refund;
use App\Entity\Ticket;
use App\Enum\OrderStatus;
use App\Enum\PerformanceStatus;
use App\Enum\TicketStatus;
use BackedEnum;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Dashboard figures (FR-70, FR-71): occupancy per performance and per zone, revenue per tariff and channel.
 *
 * A place counts as sold when its ticket is VALID or USED in a paid order: pending baskets and refunded
 * tickets are excluded, so revenue is always net of refunds. Aggregates run in SQL, not in PHP loops.
 */
final class StatisticsService
{
    /** Statuses of orders whose tickets count as sold. */
    private const PAID = [OrderStatus::Paid, OrderStatus::PartiallyRefunded];

    /** Statuses of tickets that count as sold. */
    private const SOLD = [TicketStatus::Valid, TicketStatus::Used];

    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    /**
     * @return list<array{performance: Performance, capacity: int, sold: int, rate: float, revenueInCents: int}>
     */
    public function occupancyByPerformance(): array
    {
        /** @var list<Performance> $performances */
        $performances = $this->entityManager->createQueryBuilder()
            ->select('p', 'e', 'l')
            ->from(Performance::class, 'p')
            ->join('p.event', 'e')
            ->join('p.layout', 'l')
            ->where('p.status != :draft')
            ->orderBy('p.startsAt', 'ASC')
            ->setParameter('draft', PerformanceStatus::Draft)
            ->getQuery()
            ->getResult();

        $sold = [];
        foreach ($this->soldTickets()->select('IDENTITY(t.performance) AS id', 'COUNT(t.id) AS n', 'SUM(t.unitPriceInCents) AS revenue')
            ->groupBy('t.performance')->getQuery()->getArrayResult() as $row) {
            $sold[(int) $row['id']] = ['n' => (int) $row['n'], 'revenue' => (int) $row['revenue']];
        }

        return array_map(static function (Performance $p) use ($sold): array {
            $capacity = $p->getLayout()->getCapacity();
            $count = $sold[(int) $p->getId()]['n'] ?? 0;

            return [
                'performance' => $p,
                'capacity' => $capacity,
                'sold' => $count,
                'rate' => $capacity > 0 ? $count / $capacity : 0.0,
                'revenueInCents' => $sold[(int) $p->getId()]['revenue'] ?? 0,
            ];
        }, $performances);
    }

    /**
     * @return list<array{zone: string, color: string, capacity: int, sold: int, rate: float}>
     */
    public function occupancyByZone(Performance $performance): array
    {
        $sold = [];
        foreach ($this->soldTickets()->select('IDENTITY(t.zone) AS id', 'COUNT(t.id) AS n')
            ->andWhere('t.performance = :performance')->setParameter('performance', $performance)
            ->groupBy('t.zone')->getQuery()->getArrayResult() as $row) {
            $sold[(int) $row['id']] = (int) $row['n'];
        }

        $zones = [];
        foreach ($performance->getLayout()->getZones() as $zone) {
            $capacity = $zone->getCapacity();
            $count = $sold[(int) $zone->getId()] ?? 0;
            $zones[] = [
                'zone' => $zone->getName(),
                'color' => $zone->getColor(),
                'capacity' => $capacity,
                'sold' => $count,
                'rate' => $capacity > 0 ? $count / $capacity : 0.0,
            ];
        }

        return $zones;
    }

    /**
     * Net revenue per tariff label, as printed on the tickets (BR-06).
     *
     * @return list<array{tariff: string, tickets: int, revenueInCents: int}>
     */
    public function revenueByTariff(): array
    {
        $rows = $this->soldTickets()
            ->select('t.tariffLabel AS tariff', 'COUNT(t.id) AS tickets', 'SUM(t.unitPriceInCents) AS revenue')
            ->groupBy('t.tariffLabel')
            ->orderBy('revenue', 'DESC')
            ->getQuery()->getArrayResult();

        return array_map(static fn (array $r): array => ['tariff' => (string) $r['tariff'], 'tickets' => (int) $r['tickets'], 'revenueInCents' => (int) $r['revenue']], $rows);
    }

    /**
     * @return list<array{channel: string, tickets: int, revenueInCents: int}>
     */
    public function revenueByChannel(): array
    {
        $rows = $this->soldTickets()
            ->select('o.channel AS channel', 'COUNT(t.id) AS tickets', 'SUM(t.unitPriceInCents) AS revenue')
            ->groupBy('o.channel')
            ->getQuery()->getArrayResult();

        return array_map(static fn (array $r): array => [
            'channel' => $r['channel'] instanceof BackedEnum ? (string) $r['channel']->value : (string) $r['channel'],
            'tickets' => (int) $r['tickets'],
            'revenueInCents' => (int) $r['revenue'],
        ], $rows);
    }

    /**
     * @return array{ticketsSold: int, revenueInCents: int, refundedInCents: int}
     */
    public function totals(): array
    {
        $sold = $this->soldTickets()->select('COUNT(t.id) AS n', 'COALESCE(SUM(t.unitPriceInCents), 0) AS revenue')->getQuery()->getSingleResult();
        $refunded = (int) $this->entityManager->createQueryBuilder()
            ->select('COALESCE(SUM(r.amountInCents), 0)')->from(Refund::class, 'r')
            ->getQuery()->getSingleScalarResult();

        return ['ticketsSold' => (int) $sold['n'], 'revenueInCents' => (int) $sold['revenue'], 'refundedInCents' => $refunded];
    }

    private function soldTickets(): \Doctrine\ORM\QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()
            ->from(Ticket::class, 't')
            ->join('t.order', 'o')
            ->where('t.status IN (:sold)')
            ->andWhere('o.status IN (:paid)')
            ->setParameter('sold', self::SOLD)
            ->setParameter('paid', self::PAID);
    }
}
