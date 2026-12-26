<?php

namespace Tests\Feature\Generations;

use App\Enums\GenerationStatus;
use App\Jobs\StoreGenerationImage;
use App\Models\Generation;
use App\Models\WebhookEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\Support\PixelforgeFake;
use Tests\TestCase;

class WebhookTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'whsec_test';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.pixelforge.webhook_secret' => self::SECRET]);
        Queue::fake();
        $this->freezeSecond();
    }

    public function test_a_succeeded_event_charges_the_exact_cost_plus_25_percent(): void
    {
        $generation = Generation::factory()->submitted()->create();

        $this->deliver('evt_1', $generation, 'succeeded')->assertNoContent();

        $generation->refresh();
        $this->assertSame(GenerationStatus::Succeeded, $generation->status);
        $this->assertSame(PixelforgeFake::COST, $generation->provider_cost);
        $this->assertSame(PixelforgeFake::COST_WITH_MARKUP, $generation->user_cost);
        $this->assertNotNull($generation->completed_at);
        Queue::assertPushed(StoreGenerationImage::class, 1);
    }

    public function test_a_failed_generation_is_free_and_says_why(): void
    {
        $generation = Generation::factory()->submitted()->create();

        $this->deliver('evt_1', $generation, 'failed')->assertNoContent();

        $generation->refresh();
        $this->assertSame(GenerationStatus::Failed, $generation->status);
        $this->assertSame(0, $generation->provider_cost);
        $this->assertSame(0, $generation->user_cost);
        $this->assertSame('Something went wrong on our side.', $generation->error_message);
        Queue::assertNothingPushed();
    }

    public function test_an_event_delivered_twice_is_recorded_once(): void
    {
        $generation = Generation::factory()->submitted()->create();

        $this->deliver('evt_1', $generation, 'succeeded')->assertNoContent();
        $this->deliver('evt_1', $generation, 'succeeded')->assertNoContent();

        $this->assertSame(1, WebhookEvent::count());
        $this->assertSame(PixelforgeFake::COST_WITH_MARKUP, $generation->refresh()->user_cost);
        Queue::assertPushed(StoreGenerationImage::class, 1);
    }

    public function test_a_late_event_never_moves_a_finished_generation(): void
    {
        $generation = Generation::factory()->submitted()->create();

        $this->deliver('evt_2', $generation, 'succeeded')->assertNoContent();
        $this->deliver('evt_1', $generation, 'processing')->assertNoContent();
        $this->deliver('evt_3', $generation, 'failed')->assertNoContent();

        $generation->refresh();
        $this->assertSame(GenerationStatus::Succeeded, $generation->status);
        $this->assertSame(PixelforgeFake::COST_WITH_MARKUP, $generation->user_cost);
        $this->assertSame(3, WebhookEvent::count());
    }

    public function test_an_event_that_beats_the_post_response_is_matched_by_metadata(): void
    {
        $generation = Generation::factory()->create(['provider_id' => null]);

        $this->deliver('evt_1', $generation, 'succeeded')->assertNoContent();

        $generation->refresh();
        $this->assertSame('gen_FOR_'.$generation->id, $generation->provider_id);
        $this->assertSame(PixelforgeFake::COST_WITH_MARKUP, $generation->user_cost);
    }

    public function test_a_wrong_signature_is_refused(): void
    {
        $generation = Generation::factory()->submitted()->create();

        $this->deliver('evt_1', $generation, 'succeeded', secret: 'whsec_other')->assertBadRequest();

        $this->assertNothingHappened($generation);
    }

    public function test_an_old_signature_is_refused(): void
    {
        $generation = Generation::factory()->submitted()->create();

        $this->deliver('evt_1', $generation, 'succeeded', age: 301)->assertBadRequest();

        $this->assertNothingHappened($generation);
    }

    public function test_an_unset_secret_refuses_everything(): void
    {
        config(['services.pixelforge.webhook_secret' => null]);
        $generation = Generation::factory()->submitted()->create();

        $this->deliver('evt_1', $generation, 'succeeded', secret: '')->assertBadRequest();

        $this->assertNothingHappened($generation);
    }

    public function test_an_event_we_could_not_apply_is_not_recorded_so_the_retry_works(): void
    {
        $generation = Generation::factory()->submitted()->create();
        $broken = PixelforgeFake::generation($generation, 'succeeded');
        $broken['usage'] = null;

        $this->send('evt_1', 'generation.succeeded', $broken)->assertServerError();
        $this->assertNothingHappened($generation);

        $this->deliver('evt_1', $generation, 'succeeded')->assertNoContent();
        $this->assertSame(PixelforgeFake::COST_WITH_MARKUP, $generation->refresh()->user_cost);
    }

    public function test_a_ping_is_accepted(): void
    {
        $this->send('evt_ping', 'ping', [])->assertNoContent();

        $this->assertSame(1, WebhookEvent::count());
    }

    private function deliver(
        string $eventId,
        Generation $generation,
        string $status,
        string $secret = self::SECRET,
        int $age = 0,
    ): TestResponse {
        $payload = PixelforgeFake::generation($generation, $status);

        return $this->send($eventId, "generation.{$status}", $payload, $secret, $age);
    }

    /** @param  array<string, mixed>  $payload */
    private function send(
        string $eventId,
        string $type,
        array $payload,
        string $secret = self::SECRET,
        int $age = 0,
    ): TestResponse {
        $body = (string) json_encode(['id' => $eventId, 'type' => $type, 'data' => ['object' => $payload]]);
        $timestamp = now()->getTimestamp() - $age;
        $signature = hash_hmac('sha256', "{$timestamp}.{$body}", $secret);

        return $this->call('POST', '/webhooks/pixelforge', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_PIXELFORGE_SIGNATURE' => "t={$timestamp},v1={$signature}",
        ], content: $body);
    }

    private function assertNothingHappened(Generation $generation): void
    {
        $this->assertSame(GenerationStatus::Queued, $generation->refresh()->status);
        $this->assertNull($generation->user_cost);
        $this->assertSame(0, WebhookEvent::count());
    }
}
