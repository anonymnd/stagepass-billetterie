<?php

declare(strict_types=1);

namespace App\Tests\Integration\Sales;

use App\Enum\Channel;
use App\Enum\OrderStatus;
use App\Enum\PaymentMethod;
use App\Enum\SeatStatus;
use App\Enum\TicketStatus;
use App\Exception\InvalidSelectionException;
use App\Exception\TariffNotAllowedException;
use App\Service\Sales\BoxOfficeService;
use App\Service\Sales\RefundService;
use App\Service\Ticket\TicketValidator;
use App\Tests\Integration\SalesTestCase;
use LogicException;

final class BoxOfficeTest extends SalesTestCase
{
    private BoxOfficeService $boxOffice;
    private TicketValidator $validator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->boxOffice = self::getContainer()->get(BoxOfficeService::class);
        $this->validator = self::getContainer()->get(TicketValidator::class);
    }

    public function testACashierSellsAndCashesImmediately(): void
    {
        $order = $this->boxOffice->sell($this->performance, $this->cashier, $this->seats(['A-1', 'A-2']), [], PaymentMethod::Cash);

        self::assertSame(Channel::BoxOffice, $order->getChannel());
        self::assertSame(OrderStatus::Paid, $order->getStatus());
        self::assertSame($this->cashier, $order->getSeller());
        self::assertSame(SeatStatus::Sold, $this->reload($this->inventory['A-1'])->getStatus());
    }

    public function testABoxOfficeSaleCanBeLinkedToACustomerAccount(): void
    {
        $order = $this->boxOffice->sell($this->performance, $this->cashier, $this->seats(['B-1']), [], PaymentMethod::CardTerminal, 'NADIA@stagepass.test');

        self::assertSame($this->customer, $order->getCustomer());
    }

    public function testAnUnknownCustomerEmailIsRefusedBeforeHoldingAnything(): void
    {
        try {
            $this->boxOffice->sell($this->performance, $this->cashier, $this->seats(['B-2']), [], PaymentMethod::Cash, 'inconnu@stagepass.test');
            self::fail('Unknown customer must be refused.');
        } catch (InvalidSelectionException) {
        }

        self::assertSame(SeatStatus::Available, $this->reload($this->inventory['B-2'])->getStatus());
    }

    /** BR-09: an administrator gives invitations; the free order is settled without payment. */
    public function testAnAdministratorGivesAnInvitation(): void
    {
        $order = $this->boxOffice->sell($this->performance, $this->admin, $this->seats(['B-5'], 'INVITATION'), [], PaymentMethod::Cash);

        self::assertSame(0, $order->getTotalInCents());
        $payment = $order->getPayments()->first();
        self::assertNotFalse($payment);
        self::assertSame(PaymentMethod::Free, $payment->getMethod());
    }

    public function testACashierCannotGiveInvitations(): void
    {
        $this->expectException(TariffNotAllowedException::class);

        $this->boxOffice->sell($this->performance, $this->cashier, $this->seats(['B-5'], 'INVITATION'), [], PaymentMethod::Cash);
    }

    /** AC-07 / BR-14: a ticket opens the door once. */
    public function testATicketIsAcceptedOnceAtTheDoor(): void
    {
        $order = $this->boxOffice->sell($this->performance, $this->cashier, $this->seats(['A-3']), [], PaymentMethod::Cash);
        $code = $order->getTickets()->first() ?: throw new LogicException();
        $this->clock->modify('2026-12-12 20:10:00');

        $first = $this->validator->validate($code->getCode()->toRfc4122());
        $second = $this->validator->validate($code->getCode()->toRfc4122());

        self::assertTrue($first->accepted);
        self::assertSame(TicketStatus::Used, $code->getStatus());
        self::assertFalse($second->accepted);
        self::assertStringContainsString('déjà utilisé', $second->message);
    }

    public function testATicketIsRefusedOnAnotherDay(): void
    {
        $order = $this->boxOffice->sell($this->performance, $this->cashier, $this->seats(['A-4']), [], PaymentMethod::Cash);
        $ticket = $order->getTickets()->first() ?: throw new LogicException();
        $this->clock->modify('2026-12-05 20:10:00');

        $result = $this->validator->validate($ticket->getCode()->toRfc4122());

        self::assertFalse($result->accepted);
        self::assertSame(TicketStatus::Valid, $ticket->getStatus(), 'A refused check does not consume the ticket.');
    }

    public function testARefundedTicketIsRefused(): void
    {
        $order = $this->boxOffice->sell($this->performance, $this->cashier, $this->seats(['A-5']), [], PaymentMethod::Cash);
        $ticket = $order->getTickets()->first() ?: throw new LogicException();
        self::getContainer()->get(RefundService::class)->refund($order, null, $this->admin, 'Erreur de caisse', override: true);
        $this->clock->modify('2026-12-12 20:10:00');

        $result = $this->validator->validate($ticket->getCode()->toRfc4122());

        self::assertFalse($result->accepted);
        self::assertStringContainsString('remboursé', $result->message);
    }

    public function testUnreadableAndUnknownCodesAreRefused(): void
    {
        self::assertFalse($this->validator->validate('not-a-code')->accepted);
        self::assertFalse($this->validator->validate('0b1f5a5e-1c1d-4d3b-9b59-1f0d6f0e9a11')->accepted);
    }
}
