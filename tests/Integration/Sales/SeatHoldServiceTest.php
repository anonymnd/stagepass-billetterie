<?php

declare(strict_types=1);

namespace App\Tests\Integration\Sales;

use App\Enum\OrderStatus;
use App\Enum\SeatStatus;
use App\Exception\InvalidSelectionException;
use App\Exception\SalesClosedException;
use App\Exception\SeatUnavailableException;
use App\Exception\TariffNotAllowedException;
use App\Service\Sales\ExpiredHoldReleaser;
use App\Service\Sales\HoldRequest;
use App\Service\Sales\SeatHoldService;
use App\Service\Sales\StandingSelection;
use App\Tests\Integration\SalesTestCase;

final class SeatHoldServiceTest extends SalesTestCase
{
    private SeatHoldService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = self::getContainer()->get(SeatHoldService::class);
    }

    public function testHoldsSeatsAndCreatesAPendingOrderForTenMinutes(): void
    {
        $order = $this->service->hold(HoldRequest::online($this->performance, $this->customer, $this->seats(['A-1', 'A-2'])));

        self::assertSame(OrderStatus::Pending, $order->getStatus());
        self::assertSame('2026-12-01 18:10:00', $order->getExpiresAt()?->format('Y-m-d H:i:s'));
        self::assertSame(40000, $order->getTotalInCents());
        self::assertCount(2, $order->getTickets());
        self::assertSame(SeatStatus::Held, $this->reload($this->inventory['A-1'])->getStatus());
        self::assertSame($order, $this->inventory['A-1']->getOrder());
    }

    /** AC-01 (sequential part): a held seat cannot be held by someone else. */
    public function testASeatHeldByOneBuyerIsRefusedToAnother(): void
    {
        $this->service->hold(HoldRequest::online($this->performance, $this->customer, $this->seats(['A-1'])));

        $this->expectException(SeatUnavailableException::class);
        $this->expectExceptionMessage('A-1');

        $this->service->hold(HoldRequest::online($this->performance, $this->otherCustomer, $this->seats(['A-1'])));
    }

    /** All or nothing: if one seat is taken, the free ones are not held either. */
    public function testAPartlyUnavailableSelectionHoldsNothing(): void
    {
        $this->service->hold(HoldRequest::online($this->performance, $this->customer, $this->seats(['A-1'])));

        try {
            $this->service->hold(HoldRequest::online($this->performance, $this->otherCustomer, $this->seats(['A-1', 'A-2'])));
            self::fail('The selection should have been refused.');
        } catch (SeatUnavailableException $e) {
            self::assertSame(['A-1'], $e->getSeatLabels());
        }

        self::assertSame(SeatStatus::Available, $this->reload($this->inventory['A-2'])->getStatus());
    }

    /** BR-02 / BR-03: once the hold has expired, another buyer can take the seat. */
    public function testAnExpiredHoldIsTakenOverByTheNextBuyer(): void
    {
        $first = $this->service->hold(HoldRequest::online($this->performance, $this->customer, $this->seats(['A-1'])));
        $this->clock->modify('+11 minutes');

        $second = $this->service->hold(HoldRequest::online($this->performance, $this->otherCustomer, $this->seats(['A-1'])));

        self::assertSame($second, $this->reload($this->inventory['A-1'])->getOrder());
        self::assertNotSame($first->getReference(), $second->getReference());
    }

    /** AC-02: the scheduler releases expired holds and expires the order. */
    public function testTheReleaserExpiresOldHolds(): void
    {
        $order = $this->service->hold(HoldRequest::online($this->performance, $this->customer, $this->seats(['B-3'])));
        $this->clock->modify('+11 minutes');

        $released = self::getContainer()->get(ExpiredHoldReleaser::class)->releaseExpired();

        self::assertSame(1, $released);
        self::assertSame(OrderStatus::Expired, $order->getStatus());
        self::assertSame(SeatStatus::Available, $this->reload($this->inventory['B-3'])->getStatus());
        self::assertNull($this->inventory['B-3']->getOrder());
    }

    public function testTheReleaserLeavesRunningHoldsAlone(): void
    {
        $this->service->hold(HoldRequest::online($this->performance, $this->customer, $this->seats(['B-3'])));
        $this->clock->modify('+9 minutes');

        self::assertSame(0, self::getContainer()->get(ExpiredHoldReleaser::class)->releaseExpired());
        self::assertSame(SeatStatus::Held, $this->reload($this->inventory['B-3'])->getStatus());
    }

    public function testNothingIsSoldOutsideTheSalesWindow(): void
    {
        $this->clock->modify('2026-12-12 20:05:00');

        $this->expectException(SalesClosedException::class);

        $this->service->hold(HoldRequest::online($this->performance, $this->customer, $this->seats(['A-1'])));
    }

    public function testAnOnlineOrderHoldsAtMostTenTickets(): void
    {
        $this->expectException(InvalidSelectionException::class);

        $this->service->hold(HoldRequest::online(
            $this->performance,
            $this->customer,
            $this->seats(['A-1', 'A-2', 'A-3', 'A-4', 'A-5', 'B-1', 'B-2', 'B-3', 'B-4', 'B-5']),
            [new StandingSelection($this->pit, 'FULL', 1)],
        ));
    }

    /** AC-04: group tariff refused below 10 tickets, even at the box office. */
    public function testGroupTariffNeedsTenTickets(): void
    {
        $this->expectException(TariffNotAllowedException::class);

        $this->service->hold(HoldRequest::boxOffice($this->performance, $this->cashier, $this->seats(['A-1', 'A-2'], 'GROUP')));
    }

    public function testBoxOfficeHoldsLastFiveMinutesAndRecordTheCashier(): void
    {
        $order = $this->service->hold(HoldRequest::boxOffice($this->performance, $this->cashier, $this->seats(['B-1'], 'REDUCED')));

        self::assertSame('2026-12-01 18:05:00', $order->getExpiresAt()?->format('Y-m-d H:i:s'));
        self::assertSame($this->cashier, $order->getSeller());
        self::assertNull($order->getCustomer());
        self::assertSame(15000, $order->getTotalInCents());
    }

    /** BR-05: a standing zone never sells more than its capacity. */
    public function testStandingZoneCapacityIsEnforced(): void
    {
        $this->service->hold(HoldRequest::online($this->performance, $this->customer, [], [new StandingSelection($this->pit, 'FULL', 2)]));

        $this->expectException(SeatUnavailableException::class);
        $this->expectExceptionMessage('1 place(s) restante(s)');

        $this->service->hold(HoldRequest::online($this->performance, $this->otherCustomer, [], [new StandingSelection($this->pit, 'FULL', 2)]));
    }

    public function testASeatOfAnotherPerformanceIsRejected(): void
    {
        $this->expectException(InvalidSelectionException::class);

        $this->service->hold(HoldRequest::online($this->performance, $this->customer, [999_999 => 'FULL']));
    }
}
