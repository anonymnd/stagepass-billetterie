<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\TariffType;
use App\Entity\User;
use App\Enum\Channel;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class TariffTypeTest extends TestCase
{
    public function testInvitationIsReservedToAdministratorsAtTheBoxOffice(): void
    {
        $invitation = new TariffType('invitation', 'Invitation', [Channel::BoxOffice], [User::ROLE_ADMIN]);

        self::assertSame('INVITATION', $invitation->getCode());
        self::assertFalse($invitation->isAvailableOn(Channel::Online));
        self::assertTrue($invitation->isAvailableOn(Channel::BoxOffice));
        self::assertFalse($invitation->isAllowedFor([User::ROLE_CASHIER, User::ROLE_CUSTOMER]));
        self::assertTrue($invitation->isAllowedFor([User::ROLE_ADMIN, User::ROLE_CASHIER, User::ROLE_CUSTOMER]));
    }

    public function testATariffNeedsAChannel(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new TariffType('X', 'X', [], [User::ROLE_CUSTOMER]);
    }

    public function testEveryUserIsAtLeastACustomer(): void
    {
        $user = new User('Cashier@Example.com', 'Sara', 'Idrissi');
        $user->setRoles([User::ROLE_CASHIER]);

        self::assertSame('cashier@example.com', $user->getEmail());
        self::assertEqualsCanonicalizing([User::ROLE_CASHIER, User::ROLE_CUSTOMER], $user->getRoles());
    }
}
