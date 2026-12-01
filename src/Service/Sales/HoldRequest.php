<?php

declare(strict_types=1);

namespace App\Service\Sales;

use App\Entity\Performance;
use App\Entity\User;
use App\Enum\Channel;
use App\Exception\InvalidSelectionException;

/**
 * What a buyer (online) or a cashier (box office) wants to hold.
 *
 * Immutable input of SeatHoldService. Built by the controllers from the seat map selection.
 */
final readonly class HoldRequest
{
    /**
     * @param Performance             $performance the performance being sold
     * @param array<int, string>      $seats       performanceSeatId => tariff code
     * @param list<StandingSelection> $standing    places in standing zones
     * @param User                    $actor       the customer online, the cashier at the box office
     * @param User|null               $customer    the buyer's account at the box office, if any
     */
    public function __construct(
        public Performance $performance,
        public Channel $channel,
        public User $actor,
        public array $seats = [],
        public array $standing = [],
        public ?User $customer = null,
    ) {
        if ([] === $seats && [] === $standing) {
            throw new InvalidSelectionException('Sélectionnez au moins une place.');
        }
    }

    /**
     * @param array<int, string>      $seats
     * @param list<StandingSelection> $standing
     */
    public static function online(Performance $performance, User $customer, array $seats, array $standing = []): self
    {
        return new self($performance, Channel::Online, $customer, $seats, $standing, $customer);
    }

    /**
     * @param array<int, string>      $seats
     * @param list<StandingSelection> $standing
     */
    public static function boxOffice(Performance $performance, User $cashier, array $seats, array $standing = [], ?User $customer = null): self
    {
        return new self($performance, Channel::BoxOffice, $cashier, $seats, $standing, $customer);
    }

    public function ticketCount(): int
    {
        return \count($this->seats) + array_sum(array_map(static fn (StandingSelection $s): int => $s->quantity, $this->standing));
    }
}
