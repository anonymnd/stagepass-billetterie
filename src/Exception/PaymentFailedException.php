<?php

declare(strict_types=1);

namespace App\Exception;

/** The provider refused the payment. The order is cancelled and its seats are released. */
final class PaymentFailedException extends SaleRefusedException
{
    public function __construct(string $reason)
    {
        parent::__construct(\sprintf('%s Vos places ont été libérées, vous pouvez recommencer.', $reason));
    }
}
