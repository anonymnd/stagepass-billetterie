<?php

declare(strict_types=1);

namespace App\Service\Sales;

use App\Entity\Order;
use App\Entity\Ticket;
use App\Entity\User;
use App\Enum\TicketStatus;
use App\Exception\CancellationNotAllowedException;
use App\Exception\OrderAccessDeniedException;
use DateTimeImmutable;
use Symfony\Component\Security\Core\Role\RoleHierarchyInterface;

/**
 * Who may cancel which tickets, until when, and how much is refunded (BR-10, BR-11, FR-50, FR-51).
 *
 * Pure decision logic, no persistence: unit-tested on its own.
 */
final class CancellationPolicy
{
    /** BR-10: customers cancel up to 48 hours before the performance. */
    public const CUSTOMER_DEADLINE_HOURS = 48;

    public function __construct(private readonly RoleHierarchyInterface $roleHierarchy)
    {
    }

    /**
     * Checks the cancellation and returns the amount to refund, in centimes (100 % of the price paid).
     *
     * @param list<Ticket> $tickets
     * @param bool         $override administrator override of the deadline (FR-51), needs a reason upstream
     */
    public function refundableAmount(Order $order, array $tickets, User $actor, DateTimeImmutable $now, bool $override = false): int
    {
        $isAdmin = $this->isAdmin($actor);
        if (!$isAdmin && $order->getCustomer() !== $actor) {
            throw new OrderAccessDeniedException();
        }
        if ($override && !$isAdmin) {
            throw new CancellationNotAllowedException('Seul un administrateur peut passer outre le délai d\'annulation.');
        }
        if (!$order->getStatus()->isPaid()) {
            throw new CancellationNotAllowedException('Seule une commande payée peut être annulée.');
        }
        if ([] === $tickets) {
            throw new CancellationNotAllowedException('Choisissez au moins un billet à annuler.');
        }

        $amount = 0;
        foreach ($tickets as $ticket) {
            if ($ticket->getOrder() !== $order) {
                throw new CancellationNotAllowedException('Un des billets n\'appartient pas à cette commande.');
            }
            if (TicketStatus::Valid !== $ticket->getStatus()) {
                // BR-11: a used ticket is never refunded; a refunded one cannot be refunded twice.
                throw new CancellationNotAllowedException(\sprintf('Un billet %s ne peut pas être annulé.', mb_strtolower($ticket->getStatus()->value)));
            }
            if (!$override) {
                $this->assertBeforeDeadline($ticket, $now);
            }
            $amount += $ticket->getUnitPriceInCents();
        }

        return $amount;
    }

    public function deadlineFor(Ticket $ticket): DateTimeImmutable
    {
        return $ticket->getPerformance()->getStartsAt()->modify(\sprintf('-%d hours', self::CUSTOMER_DEADLINE_HOURS));
    }

    private function assertBeforeDeadline(Ticket $ticket, DateTimeImmutable $now): void
    {
        if ($now > $this->deadlineFor($ticket)) {
            throw new CancellationNotAllowedException(\sprintf('L\'annulation n\'est plus possible moins de %d heures avant la représentation.', self::CUSTOMER_DEADLINE_HOURS));
        }
    }

    private function isAdmin(User $user): bool
    {
        return \in_array(User::ROLE_ADMIN, $this->roleHierarchy->getReachableRoleNames($user->getRoles()), true);
    }
}
