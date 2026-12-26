<?php

namespace App\Actions\Generations;

use App\Enums\GenerationStatus;
use App\Jobs\StoreGenerationImage;
use App\Models\Generation;
use App\Pixelforge\Money;
use App\Pixelforge\ProviderCost;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The only place a generation takes on what Pixelforge says about it, and so
 * the only place a user is charged. The POST response, webhooks and polling
 * all come through here, in any order and any number of times.
 */
class ApplyProviderState
{
    /** @param  array<string, mixed>  $payload  the generation object */
    public function handle(string $generationId, array $payload): void
    {
        DB::transaction(function () use ($generationId, $payload) {
            // The lock makes simultaneous deliveries wait, so the second sees the first's result.
            $generation = Generation::query()->lockForUpdate()->findOrFail($generationId);
            $status = GenerationStatus::from($payload['status']);

            if ($generation->provider_id !== null && $generation->provider_id !== $payload['id']) {
                Log::critical('Two Pixelforge generations claim one local generation.', [
                    'generation' => $generation->id,
                    'known' => $generation->provider_id,
                    'received' => $payload['id'],
                ]);

                return;
            }

            if ($generation->status->isFinal()) {
                $this->reportMissedSuccess($generation, $status, $payload);

                return;
            }

            $generation->provider_id = $payload['id'];

            // A late "queued" must not undo "processing".
            if ($status !== GenerationStatus::Queued) {
                $generation->status = $status;
            }

            if ($status === GenerationStatus::Succeeded) {
                $cost = ProviderCost::calculate($payload['usage'] ?? [], $payload['rates'] ?? []);

                $generation->usage = $payload['usage'];
                $generation->rates = $payload['rates'];
                $generation->provider_cost = $cost;
                $generation->user_cost = Money::withMarkup($cost);
            }

            if ($status === GenerationStatus::Failed) {
                $generation->provider_cost = 0;
                $generation->user_cost = 0;
                $generation->error_code = $payload['error']['code'] ?? 'generation_failed';
                $generation->error_message = $payload['error']['message'] ?? 'The image could not be generated.';
            }

            if ($status->isFinal()) {
                $generation->completed_at = CarbonImmutable::parse($payload['completed_at'] ?? now());
            }

            $generation->save();

            if ($status === GenerationStatus::Succeeded) {
                StoreGenerationImage::dispatch($generation)->afterCommit();
            }
        });
    }

    /**
     * We gave up on a generation that Pixelforge then completed and billed. The
     * user was told it was free, so it stays free, but we need to hear about it.
     *
     * @param  array<string, mixed>  $payload
     */
    private function reportMissedSuccess(Generation $generation, GenerationStatus $status, array $payload): void
    {
        if ($generation->status === GenerationStatus::Failed && $status === GenerationStatus::Succeeded) {
            Log::critical('Pixelforge billed a generation we had marked as failed.', [
                'generation' => $generation->id,
                'provider_id' => $payload['id'],
            ]);
        }
    }
}
