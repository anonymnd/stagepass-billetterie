<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Sales;

use App\Entity\Order;
use App\Entity\User;
use App\Exception\CancellationNotAllowedException;
use App\Exception\OrderAccessDeniedException;
use App\Service\Sales\CancellationPolicy;
use App\Tests\Unit\Entity\DomainFixtures;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Role\RoleHierarchy;

/**
 * The show starts 2026-12-12 20:30, so the customer deadline is 2026-12-10 20:30.
 */
final class CancellationPolicyTest extends TestCase
{
    use DomainFixtures;

    private CancellationPolicy $policy;
    private Order $order;
    private User $admin;

    protected function setUp(): void
    {
        $this->buildDomain();
        $this->policy = new CancellationPolicy(new RoleHierarchy([
            User::ROLE_CASHIER => [User::ROLE_CUSTOMER],
            User::ROLE_ADMIN => [User::ROLE_CASHIER],
        ]));
        $this->admin = new User('admin@stagepass.test', 'Amina', 'Haddad');
        $this->admin->setRoles([User::ROLE_ADMIN]);

        $this->order = $this->onlineOrder();
        $this->order->addTicket($this->priceFor($this->orchestra, 15000), $this->inventoryFor($this->seats[0]));
        $this->order->addTicket($this->priceFor($this->orchestra, 15000), $this->inventoryFor($this->seats[1]));
        $this->order->markPaid(new DateTimeImmutable('2026-12-01 18:05'));
    }

    public function testCustomerGetsTheFullPriceBackBeforeTheDeadline(): void
    {
        $amount = $this->policy->refundableAmount($this->order, $this->tickets(), $this->customer, new DateTimeImmutable('2026-12-10 20:30'));

        self::assertSame(30000, $amount);
    }

    /** AC-05: less than 48 hours before the show, the customer cannot cancel. */
    public function testCustomerCannotCancelInTheLastFortyEightHours(): void
    {
        $this->expectException(CancellationNotAllowedException::class);
        $this->expectExceptionMessage('48 heures');

        $this->policy->refundableAmount($this->order, $this->tickets(), $this->customer, new DateTimeImmutable('2026-12-11 09:00'));
    }

    public function testAdministratorCanOverrideTheDeadline(): void
    {
        $amount = $this->policy->refundableAmount($this->order, $this->tickets(), $this->admin, new DateTimeImmutable('2026-12-12 19:00'), override: true);

        self::assertSame(30000, $amount);
    }

    public function testACustomerCannotUseTheOverride(): void
    {
        $this->expectException(CancellationNotAllowedException::class);

        $this->policy->refundableAmount($this->order, $this->tickets(), $this->customer, new DateTimeImmutable('2026-12-12 19:00'), override: true);
    }

    public function testNobodyElseCancelsSomeoneElsesOrder(): void
    {
        $this->expectException(OrderAccessDeniedException::class);

        $this->policy->refundableAmount($this->order, $this->tickets(), new User('other@stagepass.test', 'Omar', 'Tazi'), new DateTimeImmutable('2026-12-02'));
    }

    /** BR-11: a used ticket is never refunded, even by an administrator. */
    public function testAUsedTicketIsNeverRefunded(): void
    {
        $this->tickets()[0]->markUsed(new DateTimeImmutable('2026-12-12 20:00'));

        $this->expectException(CancellationNotAllowedException::class);

        $this->policy->refundableAmount($this->order, $this->tickets(), $this->admin, new DateTimeImmutable('2026-12-12 20:10'), override: true);
    }

    /**
     * @return list<\App\Entity\Ticket>
     */
    private function tickets(): array
    {
        return array_values($this->order->getTickets()->toArray());
    }
}
