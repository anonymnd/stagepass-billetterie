<?php

declare(strict_types=1);

namespace App\Exception;

/** The cancellation policy refuses this cancellation (BR-10, BR-11). */
final class CancellationNotAllowedException extends SaleRefusedException
{
}
