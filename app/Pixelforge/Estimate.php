<?php

namespace App\Pixelforge;

/**
 * What a user can expect to pay, in nanodollars, markup included.
 */
final readonly class Estimate
{
    private function __construct(
        public int $low,
        public int $high,
        public int $max,
    ) {}

    /**
     * @param  array<string, mixed>  $pricing  the body of GET /v1/pricing
     */
    public static function make(array $pricing, int $characters, int $references, string $size, string $quality): self
    {
        $tokens = $pricing['tokens'];
        $text = Money::divideUp($characters, $tokens['characters_per_text_token']);

        // 0.15 arrives as a float. Make it a whole percentage before any arithmetic.
        $variance = (int) round($tokens['text_token_variance'] * 100);
        $mostText = Money::divideUp($text * (100 + $variance), 100);

        $price = fn (int $textTokens, int $reasoningTokens): int => Money::withMarkup(ProviderCost::calculate([
            'input_text_tokens' => $textTokens,
            'input_image_tokens' => $references * $tokens['per_reference_image'],
            'output_tokens' => $tokens['output'][$quality][$size],
            'reasoning_tokens' => $reasoningTokens,
        ], $pricing['rates']));

        $reasoning = $tokens['reasoning'][$quality];

        return new self(
            low: $price($text, $reasoning['min']),
            high: $price($text, $reasoning['max']),
            max: $price($mostText, $reasoning['max']),
        );
    }
}
