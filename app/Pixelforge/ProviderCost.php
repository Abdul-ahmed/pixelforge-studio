<?php

namespace App\Pixelforge;

use InvalidArgumentException;

final class ProviderCost
{
    private const TOKEN_TYPES = ['input_text_tokens', 'input_image_tokens', 'output_tokens', 'reasoning_tokens'];

    /**
     * What Pixelforge charges, in nanodollars: each token count times its rate.
     *
     * @param  array<string, mixed>  $usage
     * @param  array<string, mixed>  $rates  dollars per 1M tokens, as decimal strings
     */
    public static function calculate(array $usage, array $rates): int
    {
        $total = 0;

        foreach (self::TOKEN_TYPES as $type) {
            $tokens = $usage[$type] ?? null;
            $rate = $rates[$type] ?? null;

            // A missing number must stop the charge, not count as zero.
            if (! is_int($tokens) || $tokens < 0 || ! is_string($rate)) {
                throw new InvalidArgumentException("Pixelforge sent no usable count or rate for [{$type}].");
            }

            $total += $tokens * Money::ratePerToken($rate);
        }

        return $total;
    }
}
