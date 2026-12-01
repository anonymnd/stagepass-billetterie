<?php

declare(strict_types=1);

namespace App\Tests\Integration\Statistics;

use App\Enum\PaymentMethod;
use App\Payment\SimulatedPaymentGateway;
use App\Service\Sales\BoxOfficeService;
use App\Service\Sales\CheckoutService;
use App\Service\Sales\HoldRequest;
use App\Service\Sales\RefundService;
use App\Service\Sales\SeatHoldService;
use App\Service\Statistics\StatisticsService;
use App\Tests\Integration\SalesTestCase;

/**
 * Venue of 10 seats + 3 standing places. Sales:
 *  - online: A-1, A-2 at full price (2 x 200), then A-2 refunded
 *  - box office: B-1 reduced (150)
 *  - online, not paid: B-2 held only
 */
final class StatisticsServiceTest extends SalesTestCase
{
    private StatisticsService $statistics;

    protected function setUp(): void
    {
        parent::setUp();
        $container = self::getContainer();
        $holds = $container->get(SeatHoldService::class);
        $checkout = $container->get(CheckoutService::class);

        $online = $checkout->pay(
            $holds->hold(HoldRequest::online($this->performance, $this->customer, $this->seats(['A-1', 'A-2']))),
            $this->customer,
            PaymentMethod::CardSimulated,
            SimulatedPaymentGateway::TOKEN_SUCCESS,
        );
        $refunded = array_values(array_filter($online->getTickets()->toArray(), static fn ($t): bool => 'A-2' === $t->getPerformanceSeat()?->getSeat()->getLabel()));
        $container->get(RefundService::class)->refund($online, $refunded, $this->customer, 'Empêchement');

        $container->get(BoxOfficeService::class)->sell($this->performance, $this->cashier, $this->seats(['B-1'], 'REDUCED'), [], PaymentMethod::Cash);
        $holds->hold(HoldRequest::online($this->performance, $this->otherCustomer, $this->seats(['B-2'])));

        $this->statistics = $container->get(StatisticsService::class);
    }

    public function testOccupancyCountsOnlyPaidAndNotRefundedTickets(): void
    {
        $row = $this->statistics->occupancyByPerformance()[0];

        self::assertSame(13, $row['capacity']);
        self::assertSame(2, $row['sold'], 'A-1 and B-1; A-2 was refunded and B-2 is only held.');
        self::assertSame(35000, $row['revenueInCents']);
    }

    public function testOccupancyByZone(): void
    {
        $zones = $this->statistics->occupancyByZone($this->performance);

        self::assertSame(['Orchestre', 'Fosse'], array_column($zones, 'zone'));
        self::assertSame([2, 0], array_column($zones, 'sold'));
        self::assertEqualsWithDelta(0.2, $zones[0]['rate'], 0.0001);
    }

    public function testRevenueIsNetOfRefundsPerTariffAndChannel(): void
    {
        self::assertSame(
            [['tariff' => 'Plein tarif', 'tickets' => 1, 'revenueInCents' => 20000], ['tariff' => 'Tarif réduit', 'tickets' => 1, 'revenueInCents' => 15000]],
            $this->statistics->revenueByTariff(),
        );

        $channels = array_column($this->statistics->revenueByChannel(), 'revenueInCents', 'channel');
        self::assertEquals(['ONLINE' => 20000, 'BOX_OFFICE' => 15000], $channels); // key order is irrelevant
    }

    public function testTotals(): void
    {
        self::assertSame(['ticketsSold' => 2, 'revenueInCents' => 35000, 'refundedInCents' => 20000], $this->statistics->totals());
    }
}
