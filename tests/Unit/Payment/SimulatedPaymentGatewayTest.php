<?php

declare(strict_types=1);

namespace App\Tests\Unit\Payment;

use App\Payment\SimulatedPaymentGateway;
use PHPUnit\Framework\TestCase;

final class SimulatedPaymentGatewayTest extends TestCase
{
    public function testAnyTokenButTheFailureOnesSucceeds(): void
    {
        $result = (new SimulatedPaymentGateway())->charge('SP-2026-ABCDEF', 15000, SimulatedPaymentGateway::TOKEN_SUCCESS);

        self::assertTrue($result->succeeded);
        self::assertStringStartsWith('SIM-CH-', (string) $result->providerReference);
        self::assertNull($result->failureReason);
    }

    public function testTheDeclinedTokenFails(): void
    {
        $result = (new SimulatedPaymentGateway())->charge('SP-2026-ABCDEF', 15000, SimulatedPaymentGateway::TOKEN_DECLINED);

        self::assertFalse($result->succeeded);
        self::assertNull($result->providerReference);
        self::assertNotEmpty($result->failureReason);
    }
}
