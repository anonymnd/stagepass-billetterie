<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Sales;

use App\Service\Sales\OrderReferenceGenerator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class OrderReferenceGeneratorTest extends TestCase
{
    public function testReferenceHasYearAndUnambiguousSuffix(): void
    {
        $generator = new OrderReferenceGenerator(new MockClock('2026-12-01 18:00'));

        $reference = $generator->generate();

        self::assertMatchesRegularExpression('/^SP-2026-[2-9A-HJKMNP-Z]{6}$/', $reference);
        self::assertLessThanOrEqual(20, \strlen($reference), 'Fits the order.reference column.');
    }

    public function testReferencesDoNotRepeat(): void
    {
        $generator = new OrderReferenceGenerator(new MockClock());

        $references = array_map(static fn (): string => $generator->generate(), range(1, 1000));

        self::assertCount(1000, array_unique($references));
    }
}
