<?php

namespace App\Pixelforge;

use App\Models\Generation;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

class PixelforgeClient
{
    /** Pixelforge allows 60 a minute for the whole account; leave room for the other key. */
    private const REQUESTS_PER_MINUTE = 50;

    private const PRICING_FRESH_SECONDS = 600;

    /** @return array<string, mixed> the generation object */
    public function createGeneration(Generation $generation): array
    {
        return $this->send(fn (PendingRequest $http) => $http
            ->withHeader('Idempotency-Key', $generation->idempotency_key)
            ->post('/generations', [
                'prompt' => $generation->prompt,
                'size' => $generation->size,
                'quality' => $generation->quality,
                'reference_images' => $generation->reference_images,
                'metadata' => ['generation_id' => $generation->id],
            ]));
    }

    /** @return array<string, mixed> the generation object */
    public function getGeneration(string $providerId): array
    {
        return $this->send(fn (PendingRequest $http) => $http->get("/generations/{$providerId}"));
    }

    /**
     * Find a generation we may have created without ever seeing the response.
     *
     * @return array<string, mixed>|null
     */
    public function findByLocalId(Generation $generation): ?array
    {
        // A little slack, in case the two clocks differ.
        $oldest = $generation->created_at->subMinutes(5);
        $cursor = null;

        do {
            $page = $this->send(fn (PendingRequest $http) => $http->get('/generations', array_filter([
                'limit' => 100,
                'cursor' => $cursor,
            ])));

            foreach ($page['data'] as $candidate) {
                if (($candidate['metadata']['generation_id'] ?? null) === $generation->id) {
                    return $candidate;
                }

                if ($oldest->isAfter($candidate['created_at'])) {
                    return null;
                }
            }

            $cursor = $page['next_cursor'] ?? null;
        } while ($cursor !== null);

        return null;
    }

    /**
     * Published prices, cached. If Pixelforge is down, the last known prices
     * are good enough for an estimate; the final cost never uses these.
     *
     * @return array<string, mixed>
     */
    public function pricing(): array
    {
        $fresh = Cache::get('pixelforge.pricing');

        if ($fresh !== null) {
            return $fresh;
        }

        try {
            $pricing = Http::baseUrl(config('services.pixelforge.url'))
                ->acceptJson()->timeout(5)->get('/pricing')->throw()->json();
        } catch (Throwable $e) {
            return Cache::get('pixelforge.pricing.last_known')
                ?? throw new PixelforgeException('pricing_unavailable', 'Prices are unavailable right now.', previous: $e);
        }

        Cache::put('pixelforge.pricing', $pricing, self::PRICING_FRESH_SECONDS);
        Cache::forever('pixelforge.pricing.last_known', $pricing);

        return $pricing;
    }

    /**
     * @param  callable(PendingRequest): Response  $request
     * @return array<string, mixed>
     */
    private function send(callable $request): array
    {
        if (! RateLimiter::attempt('pixelforge-api', self::REQUESTS_PER_MINUTE, fn () => true)) {
            throw new PixelforgeException(
                PixelforgeException::THROTTLED_LOCALLY,
                'Holding back to stay within the Pixelforge rate limit.',
                retryAfter: RateLimiter::availableIn('pixelforge-api'),
            );
        }

        try {
            $response = $request(Http::baseUrl(config('services.pixelforge.url'))
                ->withToken((string) config('services.pixelforge.key'))
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(20));
        } catch (ConnectionException $e) {
            throw new PixelforgeException('no_response', 'Pixelforge did not respond.', previous: $e);
        }

        if ($response->successful() && is_array($response->json())) {
            return $response->json();
        }

        throw new PixelforgeException(
            $response->json('error.code') ?? 'unexpected_response',
            $response->json('error.message') ?? "Pixelforge answered with HTTP {$response->status()}.",
            // A 2xx we can't read tells us nothing, so treat it like a lost response.
            status: $response->successful() ? null : $response->status(),
            retryAfter: (int) $response->header('Retry-After'),
        );
    }
}
