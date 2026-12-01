<?php

declare(strict_types=1);

namespace App\Exception;

/** The basket itself is invalid: empty, too many seats, unknown seat or zone (FR-35). */
final class InvalidSelectionException extends SaleRefusedException
{
}
