<?php

namespace Tests\Feature\Generations;

use App\Actions\Generations\ApplyProviderState;
use App\Enums\GenerationStatus;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PixelforgeFake;
use Tests\TestCase;

class SubmitGenerationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Http::preventStrayRequests();
    }

    public function test_it_sends_the_saved_key_and_our_id(): void
    {
        $generation = Generation::factory()->create();
        Http::fake(['*/generations' => Http::response(PixelforgeFake::generation($generation), 202)]);

        $this->runJob($generation)->assertNotReleased();

        Http::assertSent(fn (Request $request) => $request->header('Idempotency-Key') === [$generation->idempotency_key]
            && $request['metadata'] === ['generation_id' => $generation->id]);
        $this->assertSame('gen_FOR_'.$generation->id, $generation->refresh()->provider_id);
        $this->assertSame(GenerationStatus::Queued, $generation->status);
    }

    public function test_503_and_429_are_retried_with_the_same_key_and_create_one_generation(): void
    {
        $generation = Generation::factory()->create();
        Http::fake(['*/generations' => Http::sequence()
            ->push(PixelforgeFake::error('overloaded'), 503, ['Retry-After' => '2'])
            ->push(PixelforgeFake::error('rate_limit_exceeded'), 429, ['Retry-After' => '40'])
            ->push(PixelforgeFake::generation($generation), 202)]);

        $this->runJob($generation)->assertReleased(3);
        $this->runJob($generation)->assertReleased(40);
        $this->runJob($generation)->assertNotReleased();
        // Once accepted, running it again must not send anything.
        $this->runJob($generation);

        $keys = Http::recorded()->map(fn (array $pair) => $pair[0]->header('Idempotency-Key')[0]);
        $this->assertSame(array_fill(0, 3, $generation->idempotency_key), $keys->all());
        $this->assertSame(1, Generation::count());
        $this->assertNotNull($generation->refresh()->provider_id);
    }

    public function test_it_gives_up_after_the_last_attempt_and_costs_nothing(): void
    {
        $generation = Generation::factory()->create(['submit_attempts' => SubmitGeneration::MAX_ATTEMPTS - 1]);
        Http::fake([
            '*/generations' => Http::response(PixelforgeFake::error('overloaded'), 503),
            '*/generations?*' => Http::response(['data' => [], 'next_cursor' => null]),
        ]);

        $this->runJob($generation)->assertNotReleased();

        $this->assertFailedForFree($generation, 'provider_unavailable');
    }

    public function test_a_timeout_is_retried_and_keeps_its_slot(): void
    {
        $generation = Generation::factory()->create();
        Http::fake(['*/generations' => Http::failedConnection()]);

        $this->runJob($generation)->assertReleased(3);

        $generation->refresh();
        $this->assertSame(GenerationStatus::Queued, $generation->status);
        $this->assertNotNull($generation->submitted_at);
    }

    public function test_after_only_timeouts_it_looks_for_the_generation_before_failing(): void
    {
        $generation = Generation::factory()->create(['submit_attempts' => SubmitGeneration::MAX_ATTEMPTS]);
        Http::fake(['*/generations?*' => Http::response([
            'data' => [PixelforgeFake::generation($generation, 'succeeded')],
            'next_cursor' => null,
        ])]);

        $this->runJob($generation);

        $this->assertSame(GenerationStatus::Succeeded, $generation->refresh()->status);
        $this->assertSame(PixelforgeFake::COST_WITH_MARKUP, $generation->user_cost);
    }

    /** @return array<string, array{int, string}> */
    public static function finalErrors(): array
    {
        return [
            'blocked prompt' => [400, 'content_policy_violation'],
            'reused key' => [409, 'idempotency_key_reused'],
            'invalid' => [422, 'validation_failed'],
            'bad api key' => [401, 'invalid_api_key'],
            'daily quota' => [429, 'daily_limit_exceeded'],
        ];
    }

    #[DataProvider('finalErrors')]
    public function test_a_final_error_fails_at_once_for_free(int $status, string $code): void
    {
        $generation = Generation::factory()->create();
        Http::fake(['*/generations' => Http::response(PixelforgeFake::error($code), $status)]);

        $this->runJob($generation)->assertNotReleased();

        Http::assertSentCount(1);
        $this->assertFailedForFree($generation, $code);
    }

    public function test_a_fourth_generation_waits_without_using_an_attempt(): void
    {
        Http::fake();
        Generation::factory()->count(3)->submitted()->create();
        $generation = Generation::factory()->create();

        $this->runJob($generation)->assertReleased(3);

        Http::assertNothingSent();
        $this->assertSame(0, $generation->refresh()->submit_attempts);
    }

    public function test_a_late_post_response_does_not_undo_a_webhook(): void
    {
        $generation = Generation::factory()->create();
        Http::fake(['*/generations' => function () use ($generation) {
            // The webhook lands while our request is still open.
            app(ApplyProviderState::class)
                ->handle($generation->id, PixelforgeFake::generation($generation, 'succeeded'));

            return Http::response(PixelforgeFake::generation($generation), 202);
        }]);

        $this->runJob($generation);

        $this->assertSame(GenerationStatus::Succeeded, $generation->refresh()->status);
        $this->assertSame(PixelforgeFake::COST_WITH_MARKUP, $generation->user_cost);
    }

    private function runJob(Generation $generation): SubmitGeneration
    {
        $job = (new SubmitGeneration($generation->fresh() ?? $generation))->withFakeQueueInteractions();
        app()->call([$job, 'handle']);

        return $job;
    }

    private function assertFailedForFree(Generation $generation, string $code): void
    {
        $generation->refresh();
        $this->assertSame(GenerationStatus::Failed, $generation->status);
        $this->assertSame($code, $generation->error_code);
        $this->assertNotEmpty($generation->error_message);
        $this->assertSame(0, $generation->user_cost);
        $this->assertSame(0, $generation->provider_cost);
    }
}
