<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Order;
use App\Entity\Payment;
use App\Enum\Channel;
use App\Enum\OrderStatus;
use App\Enum\PaymentMethod;
use DateTimeImmutable;
use DomainException;
use PHPUnit\Framework\TestCase;

final class OrderTest extends TestCase
{
    use DomainFixtures;

    protected function setUp(): void
    {
        $this->buildDomain();
    }

    /** AC-03 / BR-06: a sold ticket keeps its price when the tariff changes later. */
    public function testTicketPriceIsFrozenAtSaleTime(): void
    {
        $price = $this->priceFor($this->orchestra, 15000);
        $order = $this->onlineOrder();
        $ticket = $order->addTicket($price, $this->inventoryFor($this->seats[0]));

        $price->changeAmount(18000);

        self::assertSame(15000, $ticket->getUnitPriceInCents());
        self::assertSame(15000, $order->getTotalInCents());
        self::assertSame('Plein tarif', $ticket->getTariffLabel());
    }

    public function testTotalIsTheSumOfTicketPrices(): void
    {
        $order = $this->onlineOrder();
        $order->addTicket($this->priceFor($this->orchestra, 15000), $this->inventoryFor($this->seats[0]));
        $order->addTicket($this->priceFor($this->pit, 8000), null);

        self::assertSame(23000, $order->getTotalInCents());
    }

    public function testASeatedTicketNeedsASeat(): void
    {
        $this->expectException(DomainException::class);

        $this->onlineOrder()->addTicket($this->priceFor($this->orchestra), null);
    }

    /** BR-04: an order cannot be paid once its hold has expired. */
    public function testAnExpiredOrderCannotBePaid(): void
    {
        $order = $this->onlineOrder('2026-12-01 18:00', '2026-12-01 18:10');
        $order->addTicket($this->priceFor($this->orchestra), $this->inventoryFor($this->seats[0]));

        $this->expectException(DomainException::class);

        $order->markPaid(new DateTimeImmutable('2026-12-01 18:11'));
    }

    public function testPayingInTimeMarksTheOrderPaid(): void
    {
        $order = $this->onlineOrder('2026-12-01 18:00', '2026-12-01 18:10');
        $order->addTicket($this->priceFor($this->orchestra), $this->inventoryFor($this->seats[0]));

        $order->markPaid(new DateTimeImmutable('2026-12-01 18:09'));

        self::assertSame(OrderStatus::Paid, $order->getStatus());
        self::assertNull($order->getExpiresAt());
    }

    public function testRefundingSomeTicketsMakesTheOrderPartiallyRefunded(): void
    {
        $order = $this->onlineOrder();
        $first = $order->addTicket($this->priceFor($this->orchestra), $this->inventoryFor($this->seats[0]));
        $order->addTicket($this->priceFor($this->orchestra), $this->inventoryFor($this->seats[1]));
        $order->markPaid(new DateTimeImmutable('2026-12-01 18:05'));

        $first->markRefunded();
        $order->refreshRefundStatus();

        self::assertSame(OrderStatus::PartiallyRefunded, $order->getStatus());
    }

    public function testAnOnlineOrderBelongsToACustomer(): void
    {
        $this->expectException(DomainException::class);

        new Order('SP-1', Channel::Online, null, null, new DateTimeImmutable(), new DateTimeImmutable('+10 minutes'));
    }

    public function testABoxOfficeOrderRecordsTheCashier(): void
    {
        $this->expectException(DomainException::class);

        new Order('SP-1', Channel::BoxOffice, null, null, new DateTimeImmutable(), new DateTimeImmutable('+5 minutes'));
    }

    /** BR-12: the total refunded never exceeds the amount paid. */
    public function testRefundsCannotExceedThePayment(): void
    {
        $payment = new Payment($this->onlineOrder(), PaymentMethod::CardSimulated, 15000);
        $payment->succeed('SIM-1', new DateTimeImmutable());
        $payment->refund(10000, 'Partial', null, new DateTimeImmutable());

        $this->expectException(DomainException::class);

        $payment->refund(6000, 'Too much', null, new DateTimeImmutable());
    }

    /** BR-11 / BR-14: a ticket is used once and a used ticket is never refunded. */
    public function testAUsedTicketCanNeitherBeReusedNorRefunded(): void
    {
        $order = $this->onlineOrder();
        $ticket = $order->addTicket($this->priceFor($this->orchestra), $this->inventoryFor($this->seats[0]));
        $ticket->markUsed(new DateTimeImmutable('2026-12-12 20:10'));

        try {
            $ticket->markUsed(new DateTimeImmutable('2026-12-12 20:12'));
            self::fail('A ticket must not be usable twice.');
        } catch (DomainException) {
        }

        $this->expectException(DomainException::class);
        $ticket->markRefunded();
    }

    public function testTicketCodesAreUnique(): void
    {
        $order = $this->onlineOrder();
        $a = $order->addTicket($this->priceFor($this->orchestra), $this->inventoryFor($this->seats[0]));
        $b = $order->addTicket($this->priceFor($this->orchestra), $this->inventoryFor($this->seats[1]));

        self::assertNotEquals($a->getCode()->toRfc4122(), $b->getCode()->toRfc4122());
    }
}
