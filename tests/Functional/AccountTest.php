<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Event;
use App\Entity\Order;
use App\Entity\PerformanceSeat;
use App\Entity\TariffType;
use App\Entity\User;
use App\Entity\Venue;
use App\Enum\Channel;
use App\Enum\EventCategory;
use App\Enum\OrderStatus;
use App\Enum\PaymentMethod;
use App\Payment\SimulatedPaymentGateway;
use App\Service\PerformancePublisher;
use App\Service\Sales\CheckoutService;
use App\Service\Sales\HoldRequest;
use App\Service\Sales\SeatHoldService;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\MockClock;

/**
 * Customer area: orders list, order page, PDF tickets and cancellation (FR-41, FR-50, FR-62).
 */
final class AccountTest extends FunctionalTestCase
{
    private User $customer;
    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();
        $container = static::getContainer();
        $container->get(MockClock::class)->modify('2026-12-01 18:00:00');

        $venue = new Venue('Salle', 'Agadir');
        $zone = $venue->addLayout('Assis')->addSeatedZone('Orchestre', '#2563EB');
        foreach ([1, 2] as $n) {
            $zone->addSeat($venue->addSeat('A', $n, $n * 30, 0));
        }
        $full = new TariffType('FULL', 'Plein tarif', [Channel::Online], [User::ROLE_CUSTOMER]);
        $event = new Event('Hlayqia', EventCategory::Theatre, 'Conte.', 90);
        $performance = $event->schedule($zone->getLayout(), new DateTimeImmutable('2026-12-12 20:30'), new DateTimeImmutable('2026-11-01'));
        $performance->setPrice($zone, $full, 15000);
        foreach ([$venue, $full, $event] as $entity) {
            $this->em->persist($entity);
        }
        $this->em->flush();
        $container->get(PerformancePublisher::class)->publish($performance);

        $this->customer = $this->createUser('nadia@stagepass.test');
        $seats = [];
        foreach ($this->em->getRepository(PerformanceSeat::class)->findBy(['performance' => $performance]) as $row) {
            $seats[(int) $row->getId()] = 'FULL';
        }
        $order = $container->get(SeatHoldService::class)->hold(HoldRequest::online($performance, $this->customer, $seats));
        $this->order = $container->get(CheckoutService::class)->pay($order, $this->customer, PaymentMethod::CardSimulated, SimulatedPaymentGateway::TOKEN_SUCCESS);
    }

    public function testMyOrdersListsThePaidOrder(): void
    {
        $this->client->loginUser($this->customer);
        $this->client->request('GET', '/compte/commandes');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('table', $this->order->getReference());
        self::assertSelectorTextContains('table', 'Hlayqia');
    }

    public function testTheBuyerDownloadsTheTicketsAsAPdf(): void
    {
        $this->client->loginUser($this->customer);
        $this->client->request('GET', '/commande/'.$this->order->getReference().'/billets.pdf');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/pdf');
        self::assertStringContainsString('attachment', (string) $this->client->getResponse()->headers->get('Content-Disposition'));
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        self::assertStringStartsWith('%PDF-', (string) $this->client->getResponse()->getContent());
    }

    public function testAnotherCustomerCannotDownloadSomeoneElsesTickets(): void
    {
        $this->client->loginUser($this->createUser('omar@stagepass.test'));
        $this->client->request('GET', '/commande/'.$this->order->getReference().'/billets.pdf');

        self::assertResponseStatusCodeSame(403);
    }

    public function testTheBuyerCancelsOneTicketAndIsRefunded(): void
    {
        $this->client->loginUser($this->customer);
        $crawler = $this->client->request('GET', '/compte/commandes/'.$this->order->getReference());

        $form = $crawler->selectButton('Annuler et être remboursé')->form();
        $form['tickets'][0]->tick();
        $this->client->submit($form);
        $this->client->followRedirect();

        self::assertSelectorTextContains('.flash.success', 'Annulation confirmée');
        $order = static::getContainer()->get(EntityManagerInterface::class)->getRepository(Order::class)->find($this->order->getId());
        self::assertSame(OrderStatus::PartiallyRefunded, $order?->getStatus());
    }

    /** AC-05 in the interface: inside the last 48 hours, no cancellation form is offered. */
    public function testNoCancellationIsOfferedInTheLastFortyEightHours(): void
    {
        static::getContainer()->get(MockClock::class)->modify('2026-12-11 12:00:00');
        $this->client->loginUser($this->customer);
        $this->client->request('GET', '/compte/commandes/'.$this->order->getReference());

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('form[action$="/annuler"]');
        self::assertSelectorTextContains('main', 'Aucun billet ne peut plus être annulé');
    }
}
