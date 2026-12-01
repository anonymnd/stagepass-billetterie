<?php

declare(strict_types=1);

namespace App\Integration\Sheets;

use App\Entity\Order;
use App\Entity\Ticket;
use App\Enum\Channel;
use App\Enum\TicketStatus;

/**
 * One spreadsheet row per ticket (specification 10.3, tab "Ventes").
 * Amounts are written as numbers in MAD so the direction can sum them in the sheet.
 */
final class SalesRowMapper
{
    public const HEADERS = [
        'Commande', 'Billet', 'Spectacle', 'Représentation', 'Zone / rang / place', 'Tarif',
        'Prix payé (MAD)', 'Canal', 'Statut', 'Vendu le', 'Remboursé (MAD)',
    ];

    /**
     * @return list<list<string|int|float>>
     */
    public function rowsFor(Order $order): array
    {
        return array_values(array_map(fn (Ticket $t): array => $this->row($order, $t), $order->getTickets()->toArray()));
    }

    /**
     * @return list<string|int|float>
     */
    private function row(Order $order, Ticket $ticket): array
    {
        $seat = $ticket->getPerformanceSeat()?->getSeat();
        $place = null !== $seat
            ? \sprintf('%s / %s / %d', $ticket->getZone()->getName(), $seat->getRowLabel(), $seat->getNumber())
            : $ticket->getZone()->getName().' / debout';

        return [
            $order->getReference(),
            $ticket->getCode()->toRfc4122(),
            $ticket->getPerformance()->getEvent()->getTitle(),
            $ticket->getPerformance()->getStartsAt()->format('Y-m-d H:i'),
            $place,
            $ticket->getTariffLabel(),
            $ticket->getUnitPriceInCents() / 100,
            Channel::Online === $order->getChannel() ? 'En ligne' : 'Guichet',
            $this->status($ticket),
            $order->getPaidAt()?->format('Y-m-d H:i') ?? '',
            TicketStatus::Refunded === $ticket->getStatus() ? $ticket->getUnitPriceInCents() / 100 : 0,
        ];
    }

    private function status(Ticket $ticket): string
    {
        return match ($ticket->getStatus()) {
            TicketStatus::Valid => 'Payé',
            TicketStatus::Used => 'Utilisé',
            TicketStatus::Refunded => 'Remboursé',
            TicketStatus::Cancelled => 'Annulé',
        };
    }
}
