<?php

namespace App\Jobs;

use App\Actions\Generations\ApplyProviderState;
use App\Actions\Generations\FailSubmission;
use App\Models\Generation;
use App\Pixelforge\PixelforgeClient;
use App\Pixelforge\PixelforgeException;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Sends one generation to Pixelforge. Every attempt uses the same idempotency
 * key, so however often this runs, at most one generation is created.
 */
class SubmitGeneration implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public const MAX_ATTEMPTS = 5;

    /** Pixelforge's limit on generations queued or processing at once. */
    private const MAX_CONCURRENT = 3;

    /** Waiting for a slot re-queues the job, so the cap is on submit_attempts instead. */
    public int $tries = 0;

    public int $maxExceptions = 3;

    public int $timeout = 60;

    public int $uniqueFor = 3600;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public Generation $generation) {}

    public function uniqueId(): string
    {
        return $this->generation->id;
    }

    public function handle(PixelforgeClient $pixelforge, ApplyProviderState $apply, FailSubmission $fail): void
    {
        $generation = $this->generation->refresh();

        // A webhook may already have told us everything.
        if ($generation->provider_id !== null || $generation->status->isFinal()) {
            return;
        }

        if ($generation->submit_attempts >= self::MAX_ATTEMPTS) {
            $this->settle($pixelforge, $apply, $fail);

            return;
        }

        if (! $this->claimSlot()) {
            $this->release(3);

            return;
        }

        try {
            $payload = $pixelforge->createGeneration($generation);
        } catch (PixelforgeException $e) {
            $this->handleError($e, $pixelforge, $apply, $fail);

            return;
        }

        $apply->handle($generation->id, $payload);
    }

    /** Take one of the three places, or report that they are all in use. */
    private function claimSlot(): bool
    {
        return (bool) Cache::lock('pixelforge-slots', 10)->get(function (): bool {
            $inFlight = Generation::query()
                ->active()
                ->whereKeyNot($this->generation->id)
                // An hour is far beyond the slowest generation; don't let a lost one block the queue.
                ->where('submitted_at', '>', now()->subHour())
                ->count();

            if ($inFlight >= self::MAX_CONCURRENT) {
                return false;
            }

            $this->generation->update([
                'submitted_at' => now(),
                'submit_attempts' => $this->generation->submit_attempts + 1,
            ]);

            return true;
        });
    }

    private function handleError(
        PixelforgeException $e,
        PixelforgeClient $pixelforge,
        ApplyProviderState $apply,
        FailSubmission $fail,
    ): void {
        if ($e->wasThrottledLocally()) {
            $this->generation->update([
                'submitted_at' => null,
                'submit_attempts' => $this->generation->submit_attempts - 1,
            ]);
            $this->release(max(1, $e->retryAfter));

            return;
        }

        if (! $e->isRetryable()) {
            $this->reject($e, $fail);

            return;
        }

        if ($e->outcomeIsUnknown()) {
            // Keep the slot: the generation may well be running.
            $this->release(max($e->retryAfter, $this->backoffSeconds()));

            return;
        }

        // Clearly turned away (429 or 503), so give the slot back while we wait.
        $this->generation->update(['submitted_at' => null]);

        if ($this->generation->submit_attempts >= self::MAX_ATTEMPTS) {
            $this->settle($pixelforge, $apply, $fail);

            return;
        }

        $this->release(max($e->retryAfter, $this->backoffSeconds()));
    }

    /** 3, 6, 12, 24, 48 seconds. */
    private function backoffSeconds(): int
    {
        return 3 * 2 ** ($this->generation->submit_attempts - 1);
    }

    private function reject(PixelforgeException $e, FailSubmission $fail): void
    {
        $message = match ($e->errorCode) {
            'content_policy_violation', 'validation_failed' => $e->getMessage(),
            'daily_limit_exceeded' => 'The daily image limit has been reached. Please try again tomorrow.',
            default => 'The image service could not accept this request. You were not charged.',
        };

        // Anything else is our mistake (a bad key, a reused idempotency key), not the user's.
        if (! in_array($e->errorCode, ['content_policy_violation', 'daily_limit_exceeded'], true)) {
            Log::error('Pixelforge rejected a request.', [
                'generation' => $this->generation->id,
                'code' => $e->errorCode,
                'message' => $e->getMessage(),
            ]);
        }

        $fail->handle($this->generation, $e->errorCode, $message);
    }

    /**
     * Out of attempts. An earlier one may have timed out after creating the
     * generation, so look for it before telling the user it failed for free.
     */
    private function settle(PixelforgeClient $pixelforge, ApplyProviderState $apply, FailSubmission $fail): void
    {
        try {
            $payload = $pixelforge->findByLocalId($this->generation);
        } catch (PixelforgeException $e) {
            $this->release(max(60, $e->retryAfter));

            return;
        }

        if ($payload !== null) {
            $apply->handle($this->generation->id, $payload);

            return;
        }

        $fail->handle(
            $this->generation,
            'provider_unavailable',
            'The image service is too busy right now. You were not charged. Please try again in a few minutes.',
        );
    }
}
