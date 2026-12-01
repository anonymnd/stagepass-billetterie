<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Controller\Admin\EventCrudController;
use App\Controller\Admin\OrderCrudController;
use App\Controller\Admin\PerformanceCrudController;
use App\Controller\Admin\SeatingLayoutCrudController;
use App\Controller\Admin\TariffTypeCrudController;
use App\Controller\Admin\UserCrudController;
use App\Controller\Admin\VenueCrudController;
use App\Entity\Event;
use App\Entity\User;
use App\Enum\EventCategory;
use App\Tests\Functional\FunctionalTestCase;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use PHPUnit\Framework\Attributes\DataProvider;

final class BackOfficeTest extends FunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->client->loginUser($this->createUser('admin@stagepass.test', [User::ROLE_ADMIN]));
    }

    public function testDashboardOpensForAdministrators(): void
    {
        $this->client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Remplissage par représentation');
        self::assertSelectorTextContains('body', 'Recettes par tarif');
    }

    /**
     * @param class-string $controller
     */
    #[DataProvider('crudControllers')]
    public function testEveryListPageRenders(string $controller): void
    {
        $this->client->request('GET', $this->url($controller, Action::INDEX));

        self::assertResponseIsSuccessful();
    }

    /**
     * @return iterable<string, array{class-string}>
     */
    public static function crudControllers(): iterable
    {
        yield 'events' => [EventCrudController::class];
        yield 'performances' => [PerformanceCrudController::class];
        yield 'tariffs' => [TariffTypeCrudController::class];
        yield 'venue' => [VenueCrudController::class];
        yield 'layouts' => [SeatingLayoutCrudController::class];
        yield 'orders' => [OrderCrudController::class];
        yield 'users' => [UserCrudController::class];
    }

    public function testAnAdministratorCreatesAnEvent(): void
    {
        $this->client->request('GET', $this->url(EventCrudController::class, Action::NEW));
        $this->client->submitForm('Créer', [
            'Event[title]' => 'Hlayqia',
            'Event[category]' => EventCategory::Theatre->value,
            'Event[durationMinutes]' => '90',
            'Event[description]' => 'Le conte populaire porté sur scène.',
        ]);

        self::assertResponseRedirects();
        $event = $this->em->getRepository(Event::class)->findOneBy(['title' => 'Hlayqia']);
        self::assertInstanceOf(Event::class, $event);
        self::assertSame(EventCategory::Theatre, $event->getCategory());
    }

    public function testAnAdministratorCreatesACashierAccountWithAHashedPassword(): void
    {
        $this->client->request('GET', $this->url(UserCrudController::class, Action::NEW));
        $this->client->submitForm('Créer', [
            'User[email]' => 'guichet3@stagepass.test',
            'User[firstName]' => 'Siham',
            'User[lastName]' => 'Belkadi',
            'User[roles]' => [User::ROLE_CASHIER],
            'User[plainPassword]' => self::PASSWORD,
        ]);

        self::assertResponseRedirects();
        $cashier = $this->em->getRepository(User::class)->findOneBy(['email' => 'guichet3@stagepass.test']);
        self::assertInstanceOf(User::class, $cashier);
        self::assertContains(User::ROLE_CASHIER, $cashier->getRoles());
        self::assertStringStartsWith('$', $cashier->getPassword());
    }

    /**
     * @param class-string $controller
     */
    private function url(string $controller, string $action): string
    {
        return static::getContainer()->get(AdminUrlGenerator::class)
            ->setController($controller)
            ->setAction($action)
            ->generateUrl();
    }
}
