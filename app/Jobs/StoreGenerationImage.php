<?php

namespace App\Jobs;

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Pixelforge\PixelforgeClient;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Keeps our own copy of a finished image, because Pixelforge's link expires
 * after 24 hours. Separate from charging, so a failed download changes no cost.
 */
class StoreGenerationImage implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 60;

    public int $uniqueFor = 3600;

    public bool $deleteWhenMissingModels = true;

    /** @var list<int> */
    public array $backoff = [5, 15, 60, 300];

    public function __construct(public Generation $generation) {}

    public function uniqueId(): string
    {
        return $this->generation->id;
    }

    public function handle(PixelforgeClient $pixelforge): void
    {
        $generation = $this->generation->refresh();

        if ($generation->status !== GenerationStatus::Succeeded || $generation->image_path !== null) {
            return;
        }

        $url = $pixelforge->getGeneration((string) $generation->provider_id)['image_url'] ?? null;

        if ($url === null) {
            throw new RuntimeException("Pixelforge has no image for generation [{$generation->id}].");
        }

        $image = Http::connectTimeout(5)->timeout(30)->get($url)->throw()->body();

        if (! str_starts_with($image, "\x89PNG\r\n\x1a\n")) {
            throw new RuntimeException("Pixelforge sent something other than a PNG for [{$generation->id}].");
        }

        $path = "generations/{$generation->id}.png";

        if (! Storage::put($path, $image)) {
            throw new RuntimeException("Could not store the image for [{$generation->id}].");
        }

        $generation->update(['image_path' => $path]);
    }
}
