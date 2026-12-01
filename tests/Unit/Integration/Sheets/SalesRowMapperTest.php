<?php

declare(strict_types=1);

namespace App\Tests\Unit\Integration\Sheets;

use App\Integration\Sheets\SalesRowMapper;
use App\Tests\Unit\Entity\DomainFixtures;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class SalesRowMapperTest extends TestCase
{
    use DomainFixtures;

    public function testOneRowPerTicketWithTheSpecifiedColumns(): void
    {
        $this->buildDomain();
        $order = $this->onlineOrder();
        $seated = $order->addTicket($this->priceFor($this->orchestra, 20000), $this->inventoryFor($this->seats[0]));
        $order->addTicket($this->priceFor($this->pit, 9000), null);
        $order->markPaid(new DateTimeImmutable('2026-12-01 18:03'));
        $seated->markRefunded();

        $rows = (new SalesRowMapper())->rowsFor($order);

        self::assertCount(2, $rows);
        self::assertCount(\count(SalesRowMapper::HEADERS), $rows[0]);
        self::assertSame(
            ['SP-2026-000001', $seated->getCode()->toRfc4122(), 'Gnawa Night', '2026-12-12 20:30', 'Orchestra / A / 1', 'Plein tarif', 200, 'En ligne', 'Remboursé', '2026-12-01 18:03', 200],
            $rows[0],
        );
        self::assertSame('Pit / debout', $rows[1][4]);
        self::assertSame('Payé', $rows[1][8]);
        self::assertSame(0, $rows[1][10]);
    }
}
