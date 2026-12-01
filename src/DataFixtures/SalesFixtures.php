<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\Order;
use App\Entity\Payment;
use App\Entity\Performance;
use App\Entity\PerformanceSeat;
use App\Entity\Price;
use App\Entity\TariffType;
use App\Entity\User;
use App\Enum\Channel;
use App\Enum\PaymentMethod;
use App\Enum\PerformanceStatus;
use App\Enum\SeatStatus;
use App\Enum\TicketStatus;
use DateTimeImmutable;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;
use LogicException;

/**
 * About 300 orders over the published performances, built through the domain methods
 * (hold, pay, sell, refund) so the demo data obeys the same rules as real sales.
 * Random choices use a fixed seed: every run produces the same data.
 */
final class SalesFixtures extends Fixture implements DependentFixtureInterface
{
    private const SEED = 2026;

    private int $sequence = 0;

    public function load(ObjectManager $manager): void
    {
        mt_srand(self::SEED);
        $now = new DateTimeImmutable();

        $customers = [];
        for ($i = 0; $i < UserFixtures::CUSTOMER_COUNT; ++$i) {
            $customers[] = $this->getReference(UserFixtures::CUSTOMER_PREFIX.$i, User::class);
        }
        $cashiers = [
            $this->getReference(UserFixtures::CASHIER_PREFIX.'0', User::class),
            $this->getReference(UserFixtures::CASHIER_PREFIX.'1', User::class),
        ];
        $admin = $this->getReference(UserFixtures::ADMIN, User::class);
        $full = $this->getReference(TariffFixtures::FULL, TariffType::class);
        $reduced = $this->getReference(TariffFixtures::REDUCED, TariffType::class);

        for ($p = 0; $p < ProgrammeFixtures::PERFORMANCE_COUNT; ++$p) {
            $performance = $this->getReference(ProgrammeFixtures::PERFORMANCE_PREFIX.$p, Performance::class);
            if (PerformanceStatus::Draft === $performance->getStatus()) {
                continue;
            }

            $inventory = $manager->getRepository(PerformanceSeat::class)->findBy(['performance' => $performance]);
            shuffle($inventory);
            $isPast = $performance->getEndsAt() <= $now;
            $orderCount = $isPast ? mt_rand(30, 40) : mt_rand(15, 30);

            for ($o = 0; $o < $orderCount && \count($inventory) >= 4; ++$o) {
                $online = mt_rand(1, 100) <= 70;
                $customer = $customers[array_rand($customers)];
                $soldAt = $this->saleDate($performance, $now);
                $order = new Order(
                    $this->nextReference($soldAt),
                    $online ? Channel::Online : Channel::BoxOffice,
                    $online || mt_rand(0, 1) ? $customer : null,
                    $online ? null : $cashiers[array_rand($cashiers)],
                    $soldAt,
                    $soldAt->modify($online ? '+10 minutes' : '+5 minutes'),
                );

                $seats = array_splice($inventory, 0, mt_rand(1, 4));
                foreach ($seats as $row) {
                    $row->hold($order, $soldAt->modify('+10 minutes'), $soldAt);
                    $tariff = mt_rand(1, 100) <= 25 ? $reduced : $full;
                    $order->addTicket($this->priceOf($performance, $row, $tariff), $row);
                }

                $paidAt = $soldAt->modify('+3 minutes');
                $method = $online ? PaymentMethod::CardSimulated : (mt_rand(0, 1) ? PaymentMethod::Cash : PaymentMethod::CardTerminal);
                $payment = new Payment($order, $method, $order->getTotalInCents());
                $payment->succeed(\sprintf('SIM-%06d', $this->sequence), $paidAt);
                $order->markPaid($paidAt);
                foreach ($seats as $row) {
                    $row->sell($order);
                }

                // A few customers cancel their upcoming tickets (BR-10).
                if (!$isPast && mt_rand(1, 100) <= 6) {
                    $this->refundAll($order, $payment, 'Annulation par le client', null, $paidAt->modify('+2 days'));
                }

                $manager->persist($order);
            }

            // The queries below filter on seat status in the database: write the sales first.
            $manager->flush();

            if ($isPast) {
                $this->markPastTicketsUsed($performance, $manager);
                $performance->complete($now);
            }

            if (ProgrammeFixtures::CANCELLED_INDEX === $p) {
                $this->cancel($performance, $manager, $admin, $now);
            }

            $manager->flush();
        }
    }

    private function priceOf(Performance $performance, PerformanceSeat $row, TariffType $tariff): Price
    {
        return $performance->findPrice($row->getZone(), $tariff)
            ?? throw new LogicException(\sprintf('No %s price for zone %s.', $tariff->getCode(), $row->getZone()->getName()));
    }

    /** A sale date between the opening of sales and the earlier of "now" and the show. */
    private function saleDate(Performance $performance, DateTimeImmutable $now): DateTimeImmutable
    {
        $from = $performance->getSalesOpenAt()->getTimestamp();
        $to = min($now->getTimestamp(), $performance->getSalesCloseAt()->getTimestamp()) - 600;

        return (new DateTimeImmutable())->setTimestamp(mt_rand($from, max($from, $to)));
    }

    private function nextReference(DateTimeImmutable $date): string
    {
        return \sprintf('SP-%s-%06d', $date->format('Y'), ++$this->sequence);
    }

    private function refundAll(Order $order, Payment $payment, string $reason, ?User $author, DateTimeImmutable $at): void
    {
        foreach ($order->getTickets() as $ticket) {
            $ticket->markRefunded();
            $ticket->getPerformanceSeat()?->release();
        }
        $payment->refund($payment->getRefundableInCents(), $reason, $author, $at);
        $order->refreshRefundStatus();
    }

    private function markPastTicketsUsed(Performance $performance, ObjectManager $manager): void
    {
        foreach ($manager->getRepository(PerformanceSeat::class)->findBy(['performance' => $performance, 'status' => SeatStatus::Sold]) as $row) {
            $order = $row->getOrder();
            foreach ($order?->getTickets() ?? [] as $ticket) {
                if ($ticket->getPerformanceSeat() === $row && TicketStatus::Valid === $ticket->getStatus() && mt_rand(1, 100) <= 92) {
                    $ticket->markUsed($performance->getStartsAt()->modify(\sprintf('-%d minutes', mt_rand(5, 40))));
                }
            }
        }
    }

    /** BR-13: cancelling a performance refunds every paid ticket in full. */
    private function cancel(Performance $performance, ObjectManager $manager, User $admin, DateTimeImmutable $now): void
    {
        $performance->cancel('Indisponibilité de l\'artiste');

        $orders = [];
        foreach ($manager->getRepository(PerformanceSeat::class)->findBy(['performance' => $performance, 'status' => SeatStatus::Sold]) as $row) {
            if (null !== $row->getOrder()) {
                $orders[$row->getOrder()->getReference()] = $row->getOrder();
            }
        }

        foreach ($orders as $order) {
            $payment = $order->getPayments()->first();
            if (false !== $payment && $order->getStatus()->isPaid()) {
                $this->refundAll($order, $payment, 'Représentation annulée', $admin, $now);
            }
        }
    }

    public function getDependencies(): array
    {
        return [UserFixtures::class, TariffFixtures::class, ProgrammeFixtures::class];
    }
}
