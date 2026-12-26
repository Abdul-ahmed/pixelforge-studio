<?php

namespace App\Actions\Generations;

use App\Enums\GenerationStatus;
use App\Models\Generation;

class FailSubmission
{
    /** Close a generation that Pixelforge never accepted. It costs nothing. */
    public function handle(Generation $generation, string $code, string $message): void
    {
        // The conditions are part of the UPDATE, so a webhook that got here first wins.
        Generation::query()
            ->whereKey($generation->id)
            ->whereNull('provider_id')
            ->active()
            ->update([
                'status' => GenerationStatus::Failed,
                'provider_cost' => 0,
                'user_cost' => 0,
                'error_code' => $code,
                'error_message' => $message,
                'completed_at' => now(),
            ]);
    }
}
