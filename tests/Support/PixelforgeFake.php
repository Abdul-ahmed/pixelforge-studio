<?php

namespace Tests\Support;

use App\Models\Generation;

/** Responses shaped like the ones in the Pixelforge docs. */
final class PixelforgeFake
{
    public const URL = 'https://pixelforge.promptedit.dev/v1';

    public const PNG = "\x89PNG\r\n\x1a\nrest of the image";

    public const RATES = [
        'input_text_tokens' => '5.00',
        'input_image_tokens' => '10.00',
        'output_tokens' => '40.00',
        'reasoning_tokens' => '12.50',
    ];

    /** 12, 0, 1,100 and 1,000 tokens: 60,000 + 44,000,000 + 12,500,000. */
    public const COST = 56_560_000;

    public const COST_WITH_MARKUP = 70_700_000;

    /** @return array<string, mixed> */
    public static function pricing(): array
    {
        $bySize = fn (int $square, int $wide) => ['1024x1024' => $square, '1536x1024' => $wide, '1024x1536' => $wide];

        return [
            'rates' => self::RATES,
            'tokens' => [
                'characters_per_text_token' => 4,
                'text_token_variance' => 0.15,
                'per_reference_image' => 765,
                'output' => [
                    'low' => $bySize(280, 420),
                    'medium' => $bySize(1100, 1650),
                    'high' => $bySize(4300, 6450),
                ],
                'reasoning' => [
                    'low' => ['min' => 0, 'max' => 500],
                    'medium' => ['min' => 200, 'max' => 2000],
                    'high' => ['min' => 1000, 'max' => 8000],
                ],
            ],
        ];
    }

    /** @return array<string, mixed> */
    public static function generation(Generation $generation, string $status = 'queued'): array
    {
        $final = in_array($status, ['succeeded', 'failed'], true);

        return [
            'id' => $generation->provider_id ?? 'gen_FOR_'.$generation->id,
            'object' => 'generation',
            'status' => $status,
            'metadata' => ['generation_id' => $generation->id],
            'image_url' => $status === 'succeeded' ? 'https://pixelforge.promptedit.dev/images/one.png' : null,
            'usage' => $status === 'succeeded' ? [
                'input_text_tokens' => 12,
                'input_image_tokens' => 0,
                'output_tokens' => 1_100,
                'reasoning_tokens' => 1_000,
                'total_tokens' => 2_112,
            ] : null,
            'rates' => self::RATES,
            'error' => $status === 'failed'
                ? ['code' => 'internal_error', 'message' => 'Something went wrong on our side.']
                : null,
            'created_at' => now()->toIso8601ZuluString(),
            'completed_at' => $final ? now()->toIso8601ZuluString() : null,
        ];
    }

    /** @return array{error: array{code: string, message: string}} */
    public static function error(string $code): array
    {
        return ['error' => ['code' => $code, 'message' => "Pixelforge says {$code}."]];
    }
}
