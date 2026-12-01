<?php

declare(strict_types=1);

namespace App\Exception;

use DomainException;

/**
 * A sale was refused by a business rule. The message is safe to show to the buyer:
 * it says what happened and what to do next (UX principle of the specification).
 */
abstract class SaleRefusedException extends DomainException
{
}
