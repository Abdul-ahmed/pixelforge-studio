<?php

namespace Tests\Feature\Generations;

use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\PixelforgeFake;
use Tests\TestCase;

class GenerationPagesTest extends TestCase
{
    use RefreshDatabase;

    private const INPUT = [
        'prompt' => 'A lighthouse at dawn',
        'size' => '1024x1024',
        'quality' => 'medium',
        'reference_images' => [],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Http::preventStrayRequests();
        Storage::fake();
        // These tests are about the data, so they should not need a built frontend.
        $this->withoutVite();
    }

    public function test_the_history_shows_only_your_own_generations(): void
    {
        $mine = Generation::factory()->create(['user_cost' => 70_700_000]);
        Generation::factory()->create(['user_cost' => 999_000_000]);

        $this->actingAs($mine->user)->get('/generations')->assertInertia(fn (Assert $page) => $page
            ->component('generations/Index')
            ->has('generations.data', 1)
            ->where('generations.data.0.id', $mine->id)
            ->where('spent', '$0.0707'));
    }

    public function test_another_users_image_is_not_found(): void
    {
        $generation = Generation::factory()->create(['image_path' => 'generations/one.png']);
        Storage::put('generations/one.png', PixelforgeFake::PNG);

        $this->get("/generations/{$generation->id}/image")->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->get("/generations/{$generation->id}/image")->assertNotFound();
        $this->actingAs($generation->user)->get("/generations/{$generation->id}/image")->assertOk();
    }

    public function test_submitting_saves_the_estimate_and_queues_the_request(): void
    {
        $this->fakePricing();
        $user = User::factory()->create();

        $this->actingAs($user)->post('/generations', self::INPUT)->assertRedirect('/generations');

        $generation = Generation::sole();
        $this->assertSame($user->id, $generation->user_id);
        $this->assertNotEmpty($generation->idempotency_key);
        // 5 text tokens, 1,100 output, 200 to 2,000 reasoning.
        $this->assertSame(58_156_250, $generation->estimate_low);
        $this->assertSame(86_281_250, $generation->estimate_high);
        $this->assertNull($generation->user_cost);
        Queue::assertPushed(SubmitGeneration::class, 1);
    }

    public function test_the_page_gets_the_same_estimate_that_is_saved(): void
    {
        $this->fakePricing();

        $this->actingAs(User::factory()->create())
            ->getJson('/generations/estimate?characters=20&references=0&size=1024x1024&quality=medium')
            ->assertOk()
            ->assertExactJson(['low' => '$0.0582', 'high' => '$0.0863', 'max' => '$0.0863']);
    }

    public function test_nothing_is_submitted_while_prices_are_unknown(): void
    {
        Http::fake(['*/pricing' => Http::response(status: 503)]);

        $this->actingAs(User::factory()->create())->post('/generations', self::INPUT)
            ->assertSessionHasErrors('prompt');

        $this->assertSame(0, Generation::count());
    }

    public function test_bad_input_is_refused(): void
    {
        $this->actingAs(User::factory()->create())->post('/generations', [
            'prompt' => str_repeat('a', 4001),
            'size' => '1x1',
            'quality' => 'ultra',
            'reference_images' => ['ftp://example.com/a.png'],
        ])->assertSessionHasErrors(['prompt', 'size', 'quality', 'reference_images.0']);
    }

    public function test_submitting_is_limited_per_user(): void
    {
        $this->fakePricing();
        $this->actingAs(User::factory()->create());

        for ($i = 0; $i < 6; $i++) {
            $this->post('/generations', self::INPUT)->assertSessionHasNoErrors();
        }

        $this->post('/generations', self::INPUT)->assertSessionHasErrors('prompt');
        $this->assertSame(6, Generation::count());
    }

    public function test_registration_is_limited_per_address(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->post('/register', []);
        }

        $this->post('/register', [])
            ->assertSessionHasErrors(['email' => 'Too many new accounts from your network. Please try again later.']);
    }

    private function fakePricing(): void
    {
        Http::fake(['*/pricing' => Http::response(PixelforgeFake::pricing())]);
    }
}
