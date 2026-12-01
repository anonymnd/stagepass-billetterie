<?php

declare(strict_types=1);

namespace App\Service\Ticket;

use App\Entity\Ticket;

/** Outcome of a door check, shown in green or red to the cashier. */
final readonly class ValidationResult
{
    private function __construct(
        public bool $accepted,
        public string $message,
        public ?Ticket $ticket,
    ) {
    }

    public static function accepted(Ticket $ticket): self
    {
        return new self(true, 'Billet valable. Bon spectacle !', $ticket);
    }

    public static function refused(string $reason, ?Ticket $ticket = null): self
    {
        return new self(false, $reason, $ticket);
    }
}
