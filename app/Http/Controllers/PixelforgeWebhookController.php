<?php

namespace App\Http\Controllers;

use App\Actions\Generations\ApplyProviderState;
use App\Models\Generation;
use App\Models\WebhookEvent;
use App\Pixelforge\WebhookSignature;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PixelforgeWebhookController extends Controller
{
    public function __invoke(Request $request, ApplyProviderState $apply): Response
    {
        $body = $request->getContent();

        abort_unless(WebhookSignature::isValid(
            (string) $request->header('Pixelforge-Signature'),
            $body,
            (string) config('services.pixelforge.webhook_secret'),
        ), 400, 'Invalid signature.');

        $event = json_decode($body, true);
        abort_unless(is_string($event['id'] ?? null) && is_string($event['type'] ?? null), 400, 'Not an event.');

        $payload = $event['data']['object'] ?? [];

        // One transaction: if applying the event fails, the record of it goes too,
        // Pixelforge gets a 500, and its retry is treated as new.
        DB::transaction(function () use ($event, $payload, $body, $apply) {
            $isNew = WebhookEvent::query()->insertOrIgnore([
                'event_id' => $event['id'],
                'type' => $event['type'],
                'provider_id' => $payload['id'] ?? null,
                'payload' => $body,
                'processed_at' => now(),
            ]) === 1;

            if (! $isNew || ! str_starts_with($event['type'], 'generation.')) {
                return;
            }

            $generation = $this->findGeneration($payload);

            if ($generation === null) {
                Log::warning('Webhook for a generation we do not have.', ['event' => $event['id']]);

                return;
            }

            $apply->handle($generation->id, $payload);
        });

        return response()->noContent();
    }

    /**
     * Our own id comes back in the metadata, which finds the row even when the
     * webhook beats the response to our POST and we don't know the provider's id.
     *
     * @param  array<string, mixed>  $payload
     */
    private function findGeneration(array $payload): ?Generation
    {
        $localId = $payload['metadata']['generation_id'] ?? null;

        return Generation::query()->where('provider_id', $payload['id'])->first()
            ?? (is_string($localId) ? Generation::query()->whereKey($localId)->first() : null);
    }
}
