<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Repository\UserRepository;

final class SecurityTest extends FunctionalTestCase
{
    public function testHomePageIsPublic(): void
    {
        $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'programme');
    }

    public function testACustomerLogsInWithTheFormAndCsrfToken(): void
    {
        $this->createUser('nadia@stagepass.test');

        $this->client->request('GET', '/connexion');
        $this->client->submitForm('Se connecter', ['_username' => 'nadia@stagepass.test', '_password' => self::PASSWORD]);

        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertSelectorTextContains('.nav', 'Déconnexion');
    }

    public function testAWrongPasswordShowsAnError(): void
    {
        $this->createUser('nadia@stagepass.test');

        $this->client->request('GET', '/connexion');
        $this->client->submitForm('Se connecter', ['_username' => 'nadia@stagepass.test', '_password' => 'faux']);
        $this->client->followRedirect();

        self::assertSelectorExists('.flash.error');
        self::assertSelectorTextNotContains('.nav', 'Déconnexion');
    }

    public function testRegistrationCreatesACustomerAndLogsIn(): void
    {
        $this->client->request('GET', '/inscription');
        $this->client->submitForm('Créer mon compte', [
            'registration[firstName]' => 'Salma',
            'registration[lastName]' => 'Benjelloun',
            'registration[email]' => 'Salma@StagePass.test',
            'registration[plainPassword]' => self::PASSWORD,
        ]);

        self::assertResponseRedirects('/');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash.success', 'Bienvenue Salma');

        $user = static::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'salma@stagepass.test']);
        self::assertInstanceOf(User::class, $user);
        self::assertSame([User::ROLE_CUSTOMER], $user->getRoles());
        self::assertNotSame(self::PASSWORD, $user->getPassword(), 'The password is stored hashed.');
    }

    public function testRegistrationRefusesAnEmailAlreadyUsed(): void
    {
        $this->createUser('nadia@stagepass.test');

        $this->client->request('GET', '/inscription');
        $this->client->submitForm('Créer mon compte', [
            'registration[firstName]' => 'Nadia',
            'registration[lastName]' => 'Amrani',
            'registration[email]' => 'nadia@stagepass.test',
            'registration[plainPassword]' => self::PASSWORD,
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'Un compte existe déjà');
    }

    public function testRegistrationRefusesAShortPassword(): void
    {
        $this->client->request('GET', '/inscription');
        $this->client->submitForm('Créer mon compte', [
            'registration[firstName]' => 'Omar',
            'registration[lastName]' => 'Tazi',
            'registration[email]' => 'omar@stagepass.test',
            'registration[plainPassword]' => 'court',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'au moins 10 caractères');
    }

    public function testTheBackOfficeAsksAnonymousVisitorsToLogIn(): void
    {
        $this->client->request('GET', '/admin');

        self::assertResponseRedirects('/connexion');
    }

    public function testCustomersAndCashiersCannotOpenTheBackOffice(): void
    {
        $this->client->loginUser($this->createUser('client@stagepass.test'));
        $this->client->request('GET', '/admin');
        self::assertResponseStatusCodeSame(403);

        $this->client->loginUser($this->createUser('guichet@stagepass.test', [User::ROLE_CASHIER]));
        $this->client->request('GET', '/admin');
        self::assertResponseStatusCodeSame(403);
    }
}
