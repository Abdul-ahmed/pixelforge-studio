<?php

namespace App\Actions\Generations;

use App\Enums\GenerationStatus;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Models\User;
use App\Pixelforge\Estimate;
use App\Pixelforge\PixelforgeClient;
use Illuminate\Support\Str;

class CreateGeneration
{
    public function __construct(private PixelforgeClient $pixelforge) {}

    /**
     * Save the request, with its idempotency key, before anything is sent.
     *
     * @param  array{prompt: string, size: string, quality: string, reference_images?: list<string>}  $input
     */
    public function handle(User $user, array $input): Generation
    {
        $references = $input['reference_images'] ?? [];

        $estimate = Estimate::make(
            $this->pixelforge->pricing(),
            mb_strlen($input['prompt']),
            count($references),
            $input['size'],
            $input['quality'],
        );

        $generation = Generation::create([
            'user_id' => $user->id,
            'idempotency_key' => (string) Str::uuid(),
            'prompt' => $input['prompt'],
            'size' => $input['size'],
            'quality' => $input['quality'],
            'reference_images' => $references,
            'status' => GenerationStatus::Queued,
            'estimate_low' => $estimate->low,
            'estimate_high' => $estimate->high,
            'estimate_max' => $estimate->max,
        ]);

        SubmitGeneration::dispatch($generation);

        return $generation;
    }
}
