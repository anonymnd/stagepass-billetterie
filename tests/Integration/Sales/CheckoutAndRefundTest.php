<?php

declare(strict_types=1);

namespace App\Tests\Integration\Sales;

use App\Entity\Order;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Enum\PaymentMethod;
use App\Enum\PaymentStatus;
use App\Enum\PerformanceStatus;
use App\Enum\SeatStatus;
use App\Enum\TicketStatus;
use App\Exception\CancellationNotAllowedException;
use App\Exception\OrderAccessDeniedException;
use App\Exception\OrderExpiredException;
use App\Exception\PaymentFailedException;
use App\Payment\SimulatedPaymentGateway;
use App\Service\Sales\CheckoutService;
use App\Service\Sales\HoldRequest;
use App\Service\Sales\PerformanceCancellationService;
use App\Service\Sales\RefundService;
use App\Service\Sales\SeatHoldService;
use App\Tests\Integration\SalesTestCase;

final class CheckoutAndRefundTest extends SalesTestCase
{
    private SeatHoldService $holds;
    private CheckoutService $checkout;
    private RefundService $refunds;

    protected function setUp(): void
    {
        parent::setUp();
        $container = self::getContainer();
        $this->holds = $container->get(SeatHoldService::class);
        $this->checkout = $container->get(CheckoutService::class);
        $this->refunds = $container->get(RefundService::class);
    }

    public function testPayingSellsTheSeatsAndIssuesValidTickets(): void
    {
        $order = $this->buy($this->customer, ['A-1', 'A-2']);

        self::assertSame(OrderStatus::Paid, $order->getStatus());
        self::assertSame(SeatStatus::Sold, $this->reload($this->inventory['A-1'])->getStatus());
        $payment = $order->getPayments()->first();
        self::assertNotFalse($payment);
        self::assertSame(PaymentStatus::Succeeded, $payment->getStatus());
        self::assertSame(40000, $payment->getAmountInCents());
        foreach ($order->getTickets() as $ticket) {
            self::assertSame(TicketStatus::Valid, $ticket->getStatus());
        }
    }

    /** A refused payment frees the seats at once (answer to "Que devient une place dont le paiement n'aboutit pas ?"). */
    public function testARefusedPaymentCancelsTheOrderAndFreesTheSeats(): void
    {
        $order = $this->holds->hold(HoldRequest::online($this->performance, $this->customer, $this->seats(['A-1'])));

        try {
            $this->checkout->pay($order, $this->customer, PaymentMethod::CardSimulated, SimulatedPaymentGateway::TOKEN_DECLINED);
            self::fail('The payment should have been refused.');
        } catch (PaymentFailedException) {
        }

        self::assertSame(OrderStatus::Cancelled, $order->getStatus());
        self::assertSame(SeatStatus::Available, $this->reload($this->inventory['A-1'])->getStatus());
        $payment = $order->getPayments()->first();
        self::assertNotFalse($payment, 'The refused attempt is recorded.');
        self::assertSame(PaymentStatus::Failed, $payment->getStatus());
    }

    /** BR-04: paying after the hold expired is refused and the seats are released. */
    public function testPayingAfterTheHoldExpiredIsRefused(): void
    {
        $order = $this->holds->hold(HoldRequest::online($this->performance, $this->customer, $this->seats(['A-1'])));
        $this->clock->modify('+11 minutes');

        try {
            $this->checkout->pay($order, $this->customer, PaymentMethod::CardSimulated, SimulatedPaymentGateway::TOKEN_SUCCESS);
            self::fail('An expired order must not be paid.');
        } catch (OrderExpiredException) {
        }

        self::assertSame(OrderStatus::Expired, $order->getStatus());
        self::assertSame(SeatStatus::Available, $this->reload($this->inventory['A-1'])->getStatus());
        self::assertCount(0, $order->getPayments(), 'No charge is attempted on an expired order.');
    }

    public function testOnlyTheBuyerCanPayTheirOrder(): void
    {
        $order = $this->holds->hold(HoldRequest::online($this->performance, $this->customer, $this->seats(['A-1'])));

        $this->expectException(OrderAccessDeniedException::class);

        $this->checkout->pay($order, $this->otherCustomer, PaymentMethod::CardSimulated, SimulatedPaymentGateway::TOKEN_SUCCESS);
    }

    public function testBoxOfficeSaleIsPaidInCash(): void
    {
        $order = $this->holds->hold(HoldRequest::boxOffice($this->performance, $this->cashier, $this->seats(['B-1'])));

        $this->checkout->pay($order, $this->cashier, PaymentMethod::Cash);

        self::assertSame(OrderStatus::Paid, $order->getStatus());
        self::assertSame(SeatStatus::Sold, $this->reload($this->inventory['B-1'])->getStatus());
    }

    /** FR-50, FR-53: a partial cancellation refunds those tickets and puts their seats back on sale. */
    public function testCancellingOneTicketRefundsItAndReleasesItsSeat(): void
    {
        $order = $this->buy($this->customer, ['A-1', 'A-2']);
        $first = $order->getTickets()->first();
        self::assertNotFalse($first);

        $refunded = $this->refunds->refund($order, [$first], $this->customer, 'Empêchement');

        self::assertSame(20000, $refunded);
        self::assertSame(OrderStatus::PartiallyRefunded, $order->getStatus());
        self::assertSame(TicketStatus::Refunded, $first->getStatus());
        self::assertSame(SeatStatus::Available, $this->reload($this->inventory['A-1'])->getStatus());
        self::assertSame(SeatStatus::Sold, $this->reload($this->inventory['A-2'])->getStatus());

        // The released seat can be sold again.
        $resale = $this->buy($this->otherCustomer, ['A-1']);
        self::assertSame(OrderStatus::Paid, $resale->getStatus());
    }

    /** AC-05 at service level: refused less than 48 hours before the show, nothing changes. */
    public function testLateCancellationIsRefusedAndChangesNothing(): void
    {
        $order = $this->buy($this->customer, ['A-1']);
        $this->clock->modify('2026-12-11 12:00:00');

        try {
            $this->refunds->refund($order, null, $this->customer, 'Trop tard');
            self::fail('Late cancellation must be refused.');
        } catch (CancellationNotAllowedException) {
        }

        self::assertSame(OrderStatus::Paid, $order->getStatus());
        self::assertSame(SeatStatus::Sold, $this->reload($this->inventory['A-1'])->getStatus());
    }

    /** BR-12: the total refunded never exceeds what was paid, even when cancelling twice. */
    public function testATicketCannotBeRefundedTwice(): void
    {
        $order = $this->buy($this->customer, ['A-1']);
        $this->refunds->refund($order, null, $this->customer, 'Annulation');

        self::assertSame(OrderStatus::Refunded, $order->getStatus());
        $this->expectException(CancellationNotAllowedException::class);

        $this->refunds->refund($order, array_values($order->getTickets()->toArray()), $this->admin, 'Encore', override: true);
    }

    public function testAnInvitationIsCancelledWithoutARefundRecord(): void
    {
        $order = $this->holds->hold(HoldRequest::boxOffice($this->performance, $this->admin, $this->seats(['B-5'], 'INVITATION')));
        $this->checkout->pay($order, $this->admin, PaymentMethod::Free);

        self::assertSame(0, $this->refunds->refund($order, null, $this->admin, 'Invité absent'));
        self::assertSame(OrderStatus::Refunded, $order->getStatus());
        $ticket = $order->getTickets()->first();
        self::assertNotFalse($ticket);
        self::assertSame(TicketStatus::Cancelled, $ticket->getStatus());
        self::assertSame(SeatStatus::Available, $this->reload($this->inventory['B-5'])->getStatus());
    }

    /** AC-06: cancelling a performance refunds every paid ticket and stops sales. */
    public function testCancellingThePerformanceRefundsEveryBuyer(): void
    {
        $first = $this->buy($this->customer, ['A-1', 'A-2']);
        $second = $this->buy($this->otherCustomer, ['B-1']);
        $this->clock->modify('2026-12-12 10:00:00'); // inside the last 48 hours: the deadline does not apply

        $report = self::getContainer()->get(PerformanceCancellationService::class)->cancel($this->performance, $this->admin, 'Tempête');

        self::assertTrue($report->isComplete());
        self::assertSame(2, $report->refundedOrders);
        self::assertSame(60000, $report->refundedInCents);
        self::assertSame(PerformanceStatus::Cancelled, $this->performance->getStatus());
        self::assertSame(OrderStatus::Refunded, $first->getStatus());
        self::assertSame(OrderStatus::Refunded, $second->getStatus());
        self::assertFalse($this->performance->isOnSale($this->clock->now()));
    }

    /**
     * @param list<string> $labels
     */
    private function buy(User $customer, array $labels): Order
    {
        $order = $this->holds->hold(HoldRequest::online($this->performance, $customer, $this->seats($labels)));

        return $this->checkout->pay($order, $customer, PaymentMethod::CardSimulated, SimulatedPaymentGateway::TOKEN_SUCCESS);
    }
}
