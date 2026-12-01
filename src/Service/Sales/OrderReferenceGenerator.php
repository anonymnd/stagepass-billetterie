<?php

declare(strict_types=1);

namespace App\Service\Sales;

use Psr\Clock\ClockInterface;

/**
 * Human-readable order references such as SP-2026-7KQ4XM (FR-37).
 *
 * Random rather than sequential: no counter table to lock under concurrent sales, and references
 * do not reveal sales volume. Ambiguous characters (0/O, 1/I/L) are excluded so a reference can
 * be read over the phone. 31^6 ≈ 887 million values per year; the unique key catches the rare collision.
 */
final class OrderReferenceGenerator
{
    private const ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';
    private const LENGTH = 6;

    public function __construct(private readonly ClockInterface $clock)
    {
    }

    public function generate(): string
    {
        $suffix = '';
        $max = \strlen(self::ALPHABET) - 1;
        for ($i = 0; $i < self::LENGTH; ++$i) {
            $suffix .= self::ALPHABET[random_int(0, $max)];
        }

        return \sprintf('SP-%s-%s', $this->clock->now()->format('Y'), $suffix);
    }
}
