<?php

namespace Tests\Feature\Generations;

use App\Enums\GenerationStatus;
use App\Jobs\StoreGenerationImage;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Pixelforge\PixelforgeClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\PixelforgeFake;
use Tests\TestCase;

class ReconcileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Http::preventStrayRequests();
        Storage::fake();
    }

    public function test_it_finishes_a_generation_whose_webhooks_never_came(): void
    {
        $generation = Generation::factory()->submitted()->create(['updated_at' => now()->subMinutes(5)]);
        Http::fake(['*' => Http::response(PixelforgeFake::generation($generation, 'succeeded'))]);

        $this->artisan('generations:reconcile')->assertSuccessful();

        $this->assertSame(GenerationStatus::Succeeded, $generation->refresh()->status);
        $this->assertSame(PixelforgeFake::COST_WITH_MARKUP, $generation->user_cost);
    }

    public function test_it_leaves_recent_generations_alone(): void
    {
        Http::fake();
        Generation::factory()->submitted()->create();
        Generation::factory()->create();

        $this->artisan('generations:reconcile')->assertSuccessful();

        Http::assertNothingSent();
        Queue::assertNothingPushed();
    }

    public function test_it_requeues_a_lost_submission_and_a_missing_image(): void
    {
        Generation::factory()->create(['updated_at' => now()->subMinutes(5)]);
        Generation::factory()->submitted()->create([
            'status' => GenerationStatus::Succeeded,
            'completed_at' => now()->subMinutes(5),
        ]);

        $this->artisan('generations:reconcile')->assertSuccessful();

        Queue::assertPushed(SubmitGeneration::class, 1);
        Queue::assertPushed(StoreGenerationImage::class, 1);
    }

    public function test_a_finished_image_is_stored(): void
    {
        $generation = Generation::factory()->submitted()->create(['status' => GenerationStatus::Succeeded]);
        Http::fake([
            '*/v1/generations/*' => Http::response(PixelforgeFake::generation($generation, 'succeeded')),
            '*/images/*' => Http::response(PixelforgeFake::PNG),
        ]);

        (new StoreGenerationImage($generation))->handle(app(PixelforgeClient::class));

        $this->assertSame("generations/{$generation->id}.png", $generation->refresh()->image_path);
        Storage::assertExists((string) $generation->image_path);
    }
}
