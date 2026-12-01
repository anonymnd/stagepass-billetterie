<?php

declare(strict_types=1);

namespace App\Enum;

enum PaymentMethod: string
{
    /** Online card payment through the simulated gateway. */
    case CardSimulated = 'CARD_SIMULATED';
    case Cash = 'CASH';
    case CardTerminal = 'CARD_TERMINAL';
    /** Invitations: nothing to pay. */
    case Free = 'FREE';
}
