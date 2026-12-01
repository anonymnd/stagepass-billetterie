<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Sales;

use App\Entity\TariffType;
use App\Entity\User;
use App\Enum\Channel;
use App\Exception\TariffNotAllowedException;
use App\Service\Sales\TariffPolicy;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Role\RoleHierarchy;

final class TariffPolicyTest extends TestCase
{
    private TariffPolicy $policy;
    private TariffType $full;
    private TariffType $group;
    private TariffType $invitation;
    private User $customer;
    private User $cashier;
    private User $admin;

    protected function setUp(): void
    {
        // Same hierarchy as config/packages/security.yaml.
        $this->policy = new TariffPolicy(new RoleHierarchy([
            User::ROLE_CASHIER => [User::ROLE_CUSTOMER],
            User::ROLE_ADMIN => [User::ROLE_CASHIER],
        ]));

        $this->full = new TariffType('FULL', 'Plein tarif', [Channel::Online, Channel::BoxOffice], [User::ROLE_CUSTOMER]);
        $this->group = new TariffType('GROUP', 'Groupe', [Channel::BoxOffice], [User::ROLE_CASHIER], 10);
        $this->invitation = new TariffType('INVITATION', 'Invitation', [Channel::BoxOffice], [User::ROLE_ADMIN]);

        $this->customer = new User('client@stagepass.test', 'Nadia', 'Amrani');
        $this->cashier = new User('guichet@stagepass.test', 'Rachid', 'Ouali');
        $this->cashier->setRoles([User::ROLE_CASHIER]);
        $this->admin = new User('admin@stagepass.test', 'Amina', 'Haddad');
        $this->admin->setRoles([User::ROLE_ADMIN]);
    }

    public function testACustomerBuysAtFullPriceOnline(): void
    {
        $this->policy->assertAllowed($this->full, Channel::Online, $this->customer, 1);

        $this->addToAssertionCount(1);
    }

    /** AC-04: group tariff with fewer than 10 tickets is refused. */
    public function testGroupTariffNeedsTenTickets(): void
    {
        $this->expectException(TariffNotAllowedException::class);
        $this->expectExceptionMessage('10');

        $this->policy->assertAllowed($this->group, Channel::BoxOffice, $this->cashier, 6);
    }

    public function testGroupTariffIsNotSoldOnline(): void
    {
        $this->expectException(TariffNotAllowedException::class);

        $this->policy->assertAllowed($this->group, Channel::Online, $this->cashier, 12);
    }

    /** BR-09: a cashier cannot give invitations. */
    public function testCashierCannotUseTheInvitationTariff(): void
    {
        $this->expectException(TariffNotAllowedException::class);

        $this->policy->assertAllowed($this->invitation, Channel::BoxOffice, $this->cashier, 1);
    }

    public function testAdministratorInheritsCashierAndCustomerRights(): void
    {
        self::assertTrue($this->policy->isAllowed($this->invitation, Channel::BoxOffice, $this->admin));
        self::assertTrue($this->policy->isAllowed($this->group, Channel::BoxOffice, $this->admin));
        self::assertTrue($this->policy->isAllowed($this->full, Channel::Online, $this->admin));
        self::assertFalse($this->policy->isAllowed($this->group, Channel::BoxOffice, $this->customer));
    }
}
