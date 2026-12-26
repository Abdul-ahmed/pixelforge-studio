<?php

namespace Database\Factories;

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Generation> */
class GenerationFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'idempotency_key' => (string) Str::uuid(),
            'prompt' => 'A lighthouse at dawn',
            'size' => '1024x1024',
            'quality' => 'medium',
            'reference_images' => [],
            'status' => GenerationStatus::Queued,
            'estimate_low' => 58_156_250,
            'estimate_high' => 86_281_250,
            'estimate_max' => 86_287_500,
        ];
    }

    /** Accepted by Pixelforge and waiting for a result. */
    public function submitted(): static
    {
        return $this->state(fn () => [
            'provider_id' => 'gen_'.Str::ulid(),
            'submit_attempts' => 1,
            'submitted_at' => now(),
        ]);
    }
}
