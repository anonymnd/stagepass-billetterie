<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\User;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Demo accounts. All share the password below; it is a demo value, documented in INSTALL.md.
 * Emails use the reserved ".test" domain so they can never reach a real inbox.
 */
final class UserFixtures extends Fixture
{
    public const DEMO_PASSWORD = 'stagepass';
    public const ADMIN = 'user-admin';
    public const CASHIER_PREFIX = 'user-cashier-';
    public const CUSTOMER_PREFIX = 'user-customer-';
    public const CUSTOMER_COUNT = 20;

    private const CUSTOMERS = [
        ['Nadia', 'Amrani'], ['Youssef', 'El Idrissi'], ['Salma', 'Benjelloun'], ['Omar', 'Tazi'],
        ['Imane', 'Chraibi'], ['Mehdi', 'Alaoui'], ['Khadija', 'Bennani'], ['Hamza', 'Ouazzani'],
        ['Zineb', 'Berrada'], ['Anas', 'Lahlou'], ['Sara', 'Kettani'], ['Ayoub', 'Fassi'],
        ['Houda', 'Sebti'], ['Reda', 'Naciri'], ['Meryem', 'Squalli'], ['Ilyas', 'Benkirane'],
        ['Fatima Zahra', 'Mernissi'], ['Karim', 'Guessous'], ['Lina', 'Bouzoubaa'], ['Adam', 'Zniber'],
    ];

    public function __construct(private readonly UserPasswordHasherInterface $hasher)
    {
    }

    public function load(ObjectManager $manager): void
    {
        $admin = $this->create('admin@stagepass.test', 'Amina', 'Haddad', [User::ROLE_ADMIN]);
        $manager->persist($admin);
        $this->addReference(self::ADMIN, $admin);

        foreach ([['Rachid', 'Ouali'], ['Siham', 'Belkadi']] as $i => [$first, $last]) {
            $cashier = $this->create(\sprintf('guichet%d@stagepass.test', $i + 1), $first, $last, [User::ROLE_CASHIER]);
            $manager->persist($cashier);
            $this->addReference(self::CASHIER_PREFIX.$i, $cashier);
        }

        foreach (self::CUSTOMERS as $i => [$first, $last]) {
            $email = \sprintf('client%02d@stagepass.test', $i + 1);
            $customer = $this->create($email, $first, $last, []);
            $manager->persist($customer);
            $this->addReference(self::CUSTOMER_PREFIX.$i, $customer);
        }

        $manager->flush();
    }

    /**
     * @param list<string> $roles
     */
    private function create(string $email, string $first, string $last, array $roles): User
    {
        $user = new User($email, $first, $last);
        $user->setRoles($roles);
        $user->setPassword($this->hasher->hashPassword($user, self::DEMO_PASSWORD));

        return $user;
    }
}
