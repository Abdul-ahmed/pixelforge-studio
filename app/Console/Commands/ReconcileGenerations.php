<?php

namespace App\Console\Commands;

use App\Actions\Generations\ApplyProviderState;
use App\Enums\GenerationStatus;
use App\Jobs\StoreGenerationImage;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Pixelforge\PixelforgeClient;
use Illuminate\Console\Command;
use Throwable;

/**
 * The safety net for anything a webhook or a queued job should have finished.
 */
class ReconcileGenerations extends Command
{
    /** Longer than a [slow] generation spends processing. */
    private const STUCK_AFTER_MINUTES = 2;

    protected $signature = 'generations:reconcile';

    protected $description = 'Catch up on generations whose webhook, job or image download went missing';

    public function handle(PixelforgeClient $pixelforge, ApplyProviderState $apply): int
    {
        $before = now()->subMinutes(self::STUCK_AFTER_MINUTES);

        // Accepted by Pixelforge, but we never heard how it ended.
        Generation::query()->active()
            ->whereNotNull('provider_id')
            ->where('updated_at', '<', $before)
            ->oldest('updated_at')
            ->limit(20)
            ->get()
            ->each(function (Generation $generation) use ($pixelforge, $apply) {
                // Move it to the back of the line, so one bad row can't hold up the rest.
                $generation->touch();

                try {
                    $apply->handle($generation->id, $pixelforge->getGeneration((string) $generation->provider_id));
                } catch (Throwable $e) {
                    report($e);
                }
            });

        // Saved, but its job was lost. The job is unique, so a waiting one isn't doubled.
        Generation::query()->active()
            ->whereNull('provider_id')
            ->where('updated_at', '<', $before)
            ->oldest()
            ->limit(20)
            ->get()
            ->each(fn (Generation $generation) => SubmitGeneration::dispatch($generation));

        // Finished, but the image was never saved, and Pixelforge still has it.
        Generation::query()
            ->where('status', GenerationStatus::Succeeded)
            ->whereNull('image_path')
            ->whereBetween('completed_at', [now()->subDay(), $before])
            ->limit(20)
            ->get()
            ->each(fn (Generation $generation) => StoreGenerationImage::dispatch($generation));

        return self::SUCCESS;
    }
}
