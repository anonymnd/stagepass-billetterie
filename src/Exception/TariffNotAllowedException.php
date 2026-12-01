<?php

declare(strict_types=1);

namespace App\Exception;

/** The tariff cannot be used here, by this person, or for this quantity (BR-08, BR-09). */
final class TariffNotAllowedException extends SaleRefusedException
{
}
