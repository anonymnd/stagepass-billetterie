<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\TariffType;
use App\Entity\User;
use App\Enum\Channel;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;

/**
 * The four tariffs and who may use them (answer to "Qui a le droit de vendre à quel tarif ?").
 */
final class TariffFixtures extends Fixture
{
    public const FULL = 'tariff-full';
    public const REDUCED = 'tariff-reduced';
    public const GROUP = 'tariff-group';
    public const INVITATION = 'tariff-invitation';

    public function load(ObjectManager $manager): void
    {
        $both = [Channel::Online, Channel::BoxOffice];

        $tariffs = [
            self::FULL => new TariffType('FULL', 'Plein tarif', $both, [User::ROLE_CUSTOMER]),
            self::REDUCED => new TariffType('REDUCED', 'Tarif réduit', $both, [User::ROLE_CUSTOMER]),
            self::GROUP => new TariffType('GROUP', 'Tarif groupe (10+)', [Channel::BoxOffice], [User::ROLE_CASHIER], 10),
            self::INVITATION => new TariffType('INVITATION', 'Invitation', [Channel::BoxOffice], [User::ROLE_ADMIN]),
        ];

        foreach ($tariffs as $reference => $tariff) {
            $manager->persist($tariff);
            $this->addReference($reference, $tariff);
        }

        $manager->flush();
    }
}
