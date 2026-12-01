<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Event;
use App\Entity\Order;
use App\Entity\Performance;
use App\Entity\PerformanceSeat;
use App\Entity\TariffType;
use App\Entity\User;
use App\Entity\Venue;
use App\Enum\Channel;
use App\Enum\EventCategory;
use App\Enum\OrderStatus;
use App\Enum\SeatStatus;
use App\Payment\SimulatedPaymentGateway;
use App\Service\PerformancePublisher;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\MockClock;

/**
 * UC04 / UC05 through HTTP: seat map, reserve, pay, confirmation, and the refusals in between.
 * The test clock is 2026-12-01 18:00; the performance is on 12 December.
 */
final class PurchaseFlowTest extends FunctionalTestCase
{
    private Performance $performance;
    private User $customer;

    /** @var array<string, PerformanceSeat> */
    private array $inventory = [];

    protected function setUp(): void
    {
        parent::setUp();
        static::getContainer()->get(MockClock::class)->modify('2026-12-01 18:00:00');

        $venue = new Venue('Salle', 'Agadir');
        $layout = $venue->addLayout('Assis');
        $zone = $layout->addSeatedZone('Orchestre', '#2563EB');
        foreach ([1, 2, 3] as $n) {
            $zone->addSeat($venue->addSeat('A', $n, $n * 30, 0));
        }
        $full = new TariffType('FULL', 'Plein tarif', [Channel::Online, Channel::BoxOffice], [User::ROLE_CUSTOMER]);
        $event = new Event('Nuit Gnaoua', EventCategory::Concert, 'Concert.', 120);
        $this->performance = $event->schedule($layout, new DateTimeImmutable('2026-12-12 20:30'), new DateTimeImmutable('2026-11-01 10:00'));
        $this->performance->setPrice($zone, $full, 20000);
        foreach ([$venue, $full, $event] as $entity) {
            $this->em->persist($entity);
        }
        $this->em->flush();
        static::getContainer()->get(PerformancePublisher::class)->publish($this->performance);
        foreach ($this->em->getRepository(PerformanceSeat::class)->findBy(['performance' => $this->performance]) as $row) {
            $this->inventory[$row->getSeat()->getLabel()] = $row;
        }

        $this->customer = $this->createUser('nadia@stagepass.test');
    }

    public function testAnonymousVisitorsSeeTheMapAndAreAskedToLogIn(): void
    {
        $this->client->request('GET', '/representation/'.$this->performance->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(3, '[data-seat-map] .seat');
        self::assertSelectorTextContains('.booking-summary', 'Connectez-vous pour réserver');
    }

    public function testACustomerReservesPaysAndGetsAConfirmation(): void
    {
        $this->client->loginUser($this->customer);
        $crawler = $this->client->request('GET', '/representation/'.$this->performance->getId());

        $form = $crawler->filter('[data-booking-form]')->form();
        $values = $form->getPhpValues();
        $values['seats'] = [(string) $this->inventory['A-2']->getId() => 'FULL'];
        $this->client->request('POST', $form->getUri(), $values);

        $order = $this->em->getRepository(Order::class)->findOneBy(['customer' => $this->customer]);
        self::assertInstanceOf(Order::class, $order);
        self::assertResponseRedirects('/commande/'.$order->getReference().'/paiement');

        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('main', 'A-2');
        $this->client->submit($crawler->filter('form[action$="/payer"]')->form(['payment_token' => SimulatedPaymentGateway::TOKEN_SUCCESS]));

        self::assertResponseRedirects('/commande/'.$order->getReference().'/confirmation');
        $this->client->followRedirect();
        self::assertSelectorTextContains('h1', 'confirmée');
        $this->em->refresh($order);
        self::assertSame(OrderStatus::Paid, $order->getStatus());
    }

    public function testATakenSeatIsRefusedWithAClearMessage(): void
    {
        $other = $this->createUser('omar@stagepass.test');
        $this->client->loginUser($other);
        $this->reserve(['A-1']);

        $this->client->loginUser($this->customer);
        $this->reserve(['A-1']);

        self::assertResponseRedirects('/representation/'.$this->performance->getId());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash.error', 'La place A-1 vient d\'être prise');
    }

    public function testADeclinedCardFreesTheSeatAndSaysSo(): void
    {
        $this->client->loginUser($this->customer);
        $this->reserve(['A-3']);
        $crawler = $this->client->followRedirect();

        $this->client->submit($crawler->filter('form[action$="/payer"]')->form(['payment_token' => SimulatedPaymentGateway::TOKEN_DECLINED]));
        $this->client->followRedirect();

        self::assertSelectorTextContains('.flash.error', 'Paiement refusé');
        // The kernel reboots between requests: read the seat through the current entity manager.
        $seat = static::getContainer()->get(EntityManagerInterface::class)->find(PerformanceSeat::class, $this->inventory['A-3']->getId());
        self::assertSame(SeatStatus::Available, $seat?->getStatus());
    }

    public function testNobodyElseCanOpenOrPayYourOrder(): void
    {
        $this->client->loginUser($this->customer);
        $this->reserve(['A-1']);
        $order = $this->em->getRepository(Order::class)->findOneBy(['customer' => $this->customer]);
        self::assertInstanceOf(Order::class, $order);

        $this->client->loginUser($this->createUser('omar@stagepass.test'));
        $this->client->request('GET', '/commande/'.$order->getReference().'/paiement');
        self::assertResponseStatusCodeSame(403);

        $this->client->request('POST', '/commande/'.$order->getReference().'/payer', ['payment_token' => SimulatedPaymentGateway::TOKEN_SUCCESS]);
        self::assertResponseStatusCodeSame(403);
    }

    public function testReservingWithoutTheCsrfTokenIsRefused(): void
    {
        $this->client->loginUser($this->customer);
        $this->client->request('POST', '/representation/'.$this->performance->getId().'/reserver', ['seats' => [$this->inventory['A-1']->getId() => 'FULL']]);

        self::assertResponseStatusCodeSame(403);
    }

    /**
     * @param list<string> $labels
     */
    private function reserve(array $labels): void
    {
        $crawler = $this->client->request('GET', '/representation/'.$this->performance->getId());
        $form = $crawler->filter('[data-booking-form]')->form();
        $values = $form->getPhpValues();
        $values['seats'] = [];
        foreach ($labels as $label) {
            $values['seats'][(string) $this->inventory[$label]->getId()] = 'FULL';
        }
        $this->client->request('POST', $form->getUri(), $values);
    }
}
