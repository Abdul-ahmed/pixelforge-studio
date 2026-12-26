<?php

namespace App\Pixelforge;

use InvalidArgumentException;

/**
 * All money is an integer number of nanodollars ($1 = 1,000,000,000).
 */
final class Money
{
    /** Users pay the provider's cost plus 25%, which is five quarters of it. */
    public static function withMarkup(int $providerCost): int
    {
        return self::divideUp($providerCost * 5, 4);
    }

    /** Integer division, rounding up. Only for non-negative numbers. */
    public static function divideUp(int $amount, int $divisor): int
    {
        return intdiv($amount + $divisor - 1, $divisor);
    }

    /**
     * Turn "12.50" dollars per 1M tokens into 12500 nanodollars per token.
     *
     * Pixelforge reports costs to nine decimals, so a rate has at most three.
     * Anything finer would have to be rounded, so it is refused instead.
     */
    public static function ratePerToken(string $dollarsPerMillion): int
    {
        if (preg_match('/^(\d+)(?:\.(\d{1,3})0*)?$/', $dollarsPerMillion, $parts) !== 1) {
            throw new InvalidArgumentException("Unsupported Pixelforge rate [{$dollarsPerMillion}].");
        }

        return (int) $parts[1] * 1000 + (int) str_pad($parts[2] ?? '', 3, '0');
    }

    /** Four decimals, for people to read. */
    public static function display(int $nanodollars): string
    {
        $rounded = intdiv($nanodollars + 50_000, 100_000);

        return sprintf('$%d.%04d', intdiv($rounded, 10_000), $rounded % 10_000);
    }

    /** All nine decimals, the same format Pixelforge uses. */
    public static function exact(int $nanodollars): string
    {
        return sprintf('$%d.%09d', intdiv($nanodollars, 1_000_000_000), $nanodollars % 1_000_000_000);
    }
}
