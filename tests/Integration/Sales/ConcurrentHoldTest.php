<?php

declare(strict_types=1);

namespace App\Tests\Integration\Sales;

use App\Exception\SeatsBusyException;
use App\Exception\SeatUnavailableException;
use App\Service\Sales\HoldRequest;
use App\Service\Sales\SeatHoldService;
use App\Tests\Integration\SalesTestCase;
use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use Doctrine\Common\DataFixtures\Purger\ORMPurger;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;

/**
 * AC-01 / NFR-01: two buyers, one seat, at the same instant.
 *
 * A second, independent database connection plays the "other buyer": it locks seat A-1 and keeps its
 * transaction open. The service must wait on the row lock instead of reading a stale "available" seat,
 * and once the other buyer commits, it must see the seat as taken. Data is committed for real, so this
 * class opts out of the per-test rollback and purges the tables itself.
 */
#[SkipDatabaseRollback]
final class ConcurrentHoldTest extends SalesTestCase
{
    private Connection $otherBuyer;

    protected function setUp(): void
    {
        self::bootKernel();
        $em = self::getContainer()->get('doctrine.orm.entity_manager');
        if (!$em->getConnection()->getDatabasePlatform() instanceof AbstractMySQLPlatform) {
            self::markTestSkipped('Row locking is tested against MySQL/MariaDB only.');
        }
        (new ORMPurger($em))->purge();

        parent::setUp();

        $this->otherBuyer = DriverManager::getConnection($this->em->getConnection()->getParams());
        // Fail fast instead of waiting 50 s: the service retries once, then reports SeatsBusyException.
        $this->em->getConnection()->executeStatement('SET SESSION innodb_lock_wait_timeout = 1');
    }

    protected function tearDown(): void
    {
        if (isset($this->otherBuyer)) {
            if ($this->otherBuyer->isTransactionActive()) {
                $this->otherBuyer->rollBack();
            }
            $this->otherBuyer->close();
        }
        if (isset($this->em)) {
            (new ORMPurger($this->em))->purge();
        }

        parent::tearDown();
    }

    public function testASeatLockedByAnotherBuyerIsNeverSoldTwice(): void
    {
        $seatId = (int) $this->inventory['A-1']->getId();
        $service = self::getContainer()->get(SeatHoldService::class);

        // The other buyer is in the middle of holding A-1: row locked, transaction not committed yet.
        $this->otherBuyer->beginTransaction();
        $this->otherBuyer->executeQuery('SELECT id FROM performance_seat WHERE id = ? FOR UPDATE', [$seatId]);
        $this->otherBuyer->executeStatement(
            "UPDATE performance_seat SET status = 'HELD', hold_expires_at = ?, version = version + 1 WHERE id = ?",
            ['2026-12-01 18:10:00', $seatId],
        );

        // We cannot read past the lock: the service waits, retries once, then gives up cleanly.
        try {
            $service->hold(HoldRequest::online($this->performance, $this->customer, $this->seats(['A-1'])));
            self::fail('The service must not sell a seat locked by another transaction.');
        } catch (SeatsBusyException) {
        }

        // The other buyer commits: now the seat is visibly taken.
        $this->otherBuyer->commit();

        $this->expectException(SeatUnavailableException::class);
        $service->hold(HoldRequest::online($this->performance, $this->customer, $this->seats(['A-1'])));
    }

    public function testOtherSeatsStayAvailableWhileOneIsLocked(): void
    {
        $this->otherBuyer->beginTransaction();
        $this->otherBuyer->executeQuery('SELECT id FROM performance_seat WHERE id = ? FOR UPDATE', [(int) $this->inventory['A-1']->getId()]);

        // Row-level locks: buying A-2 is not blocked by someone holding A-1.
        $order = self::getContainer()->get(SeatHoldService::class)
            ->hold(HoldRequest::online($this->performance, $this->customer, $this->seats(['A-2'])));

        self::assertCount(1, $order->getTickets());
    }
}
