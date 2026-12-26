<?php

namespace Tests\Unit\Pixelforge;

use App\Pixelforge\Estimate;
use App\Pixelforge\Money;
use App\Pixelforge\ProviderCost;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\PixelforgeFake;

class MoneyTest extends TestCase
{
    /** @return array<string, array{string, int}> */
    public static function rates(): array
    {
        return [
            'whole dollars' => ['5', 5_000],
            'two decimals' => ['12.50', 12_500],
            'one decimal' => ['0.5', 500],
            'three decimals' => ['0.075', 75],
            'trailing zeros' => ['40.00000', 40_000],
        ];
    }

    #[DataProvider('rates')]
    public function test_a_rate_becomes_whole_nanodollars_per_token(string $rate, int $expected): void
    {
        $this->assertSame($expected, Money::ratePerToken($rate));
    }

    public function test_a_rate_too_fine_to_be_exact_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::ratePerToken('0.0375');
    }

    public function test_the_documented_worked_example_is_exact(): void
    {
        $cost = ProviderCost::calculate([
            'input_text_tokens' => 115,
            'input_image_tokens' => 1_530,
            'output_tokens' => 6_450,
            'reasoning_tokens' => 8_000,
        ], PixelforgeFake::RATES);

        $this->assertSame(373_875_000, $cost);
        $this->assertSame(467_343_750, Money::withMarkup($cost));
        $this->assertSame('$0.467343750', Money::exact(Money::withMarkup($cost)));
    }

    public function test_a_missing_token_count_is_an_error_and_not_zero(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ProviderCost::calculate(['input_text_tokens' => 1], PixelforgeFake::RATES);
    }

    public function test_a_fraction_of_a_nanodollar_rounds_up(): void
    {
        $this->assertSame(5, Money::withMarkup(4));
        $this->assertSame(7, Money::withMarkup(5));
    }

    public function test_money_is_rounded_only_for_display(): void
    {
        $this->assertSame('$0.0583', Money::display(58_281_250));
        $this->assertSame('$1.0000', Money::display(999_999_999));
        $this->assertSame('$12.0000', Money::display(12_000_000_000));
    }

    public function test_the_estimate_matches_the_documented_maximum(): void
    {
        $estimate = Estimate::make(PixelforgeFake::pricing(), 400, 2, '1536x1024', 'high');

        // Provider cost: text 100 tokens, 1,530 image, 6,450 output, 1,000 to 8,000 reasoning.
        $this->assertSame(Money::withMarkup(286_300_000), $estimate->low);
        $this->assertSame(Money::withMarkup(373_800_000), $estimate->high);
        $this->assertSame(467_343_750, $estimate->max);
    }

    public function test_a_partial_text_token_counts_as_a_whole_one(): void
    {
        $five = Estimate::make(PixelforgeFake::pricing(), 5, 0, '1024x1024', 'low');
        $eight = Estimate::make(PixelforgeFake::pricing(), 8, 0, '1024x1024', 'low');

        $this->assertSame($eight->low, $five->low);
    }
}
