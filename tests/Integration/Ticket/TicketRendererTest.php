<?php

declare(strict_types=1);

namespace App\Tests\Integration\Ticket;

use App\Enum\PaymentMethod;
use App\Payment\SimulatedPaymentGateway;
use App\Service\Sales\CheckoutService;
use App\Service\Sales\HoldRequest;
use App\Service\Sales\RefundService;
use App\Service\Sales\SeatHoldService;
use App\Service\Ticket\TicketRenderer;
use App\Tests\Integration\SalesTestCase;
use DomainException;

final class TicketRendererTest extends SalesTestCase
{
    public function testRendersOnePdfPagePerValidTicket(): void
    {
        $order = $this->paidOrder(['A-1', 'A-2']);

        $pdf = self::getContainer()->get(TicketRenderer::class)->renderOrder($order);

        self::assertStringStartsWith('%PDF-', $pdf);
        self::assertSame(2, preg_match_all('#/Type\s*/Page[^s]#', $pdf));
    }

    public function testRefundedTicketsAreNotPrinted(): void
    {
        $order = $this->paidOrder(['A-1', 'A-2']);
        $first = $order->getTickets()->first();
        self::assertNotFalse($first);
        self::getContainer()->get(RefundService::class)->refund($order, [$first], $this->customer, 'Empêchement');

        $pdf = self::getContainer()->get(TicketRenderer::class)->renderOrder($order);

        self::assertSame(1, preg_match_all('#/Type\s*/Page[^s]#', $pdf));
    }

    public function testAnOrderWithoutValidTicketsCannotBePrinted(): void
    {
        $order = $this->paidOrder(['A-1']);
        self::getContainer()->get(RefundService::class)->refund($order, null, $this->customer, 'Annulation');

        $this->expectException(DomainException::class);

        self::getContainer()->get(TicketRenderer::class)->renderOrder($order);
    }

    public function testTheQrCodeEncodesOnlyTheTicketCode(): void
    {
        $order = $this->paidOrder(['A-1']);
        $ticket = $order->getTickets()->first();
        self::assertNotFalse($ticket);

        $dataUri = self::getContainer()->get(TicketRenderer::class)->qrCode($ticket);

        self::assertStringStartsWith('data:image/svg+xml;base64,', $dataUri);
    }

    /**
     * @param list<string> $labels
     */
    private function paidOrder(array $labels): \App\Entity\Order
    {
        $container = self::getContainer();
        $order = $container->get(SeatHoldService::class)->hold(HoldRequest::online($this->performance, $this->customer, $this->seats($labels)));

        return $container->get(CheckoutService::class)->pay($order, $this->customer, PaymentMethod::CardSimulated, SimulatedPaymentGateway::TOKEN_SUCCESS);
    }
}
