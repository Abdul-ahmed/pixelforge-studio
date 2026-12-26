<?php

namespace App\Http\Resources;

use App\Models\Generation;
use App\Pixelforge\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Generation */
class GenerationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'prompt' => $this->prompt,
            'size' => $this->size,
            'quality' => $this->quality,
            'references' => count($this->reference_images),
            'status' => $this->status->value,
            'estimate' => Money::display($this->estimate_low).' – '.Money::display($this->estimate_high),
            'estimate_max' => Money::display($this->estimate_max),
            'cost' => $this->user_cost === null ? null : Money::display($this->user_cost),
            'cost_exact' => $this->user_cost === null ? null : Money::exact($this->user_cost),
            'image_url' => $this->image_path === null ? null : route('generations.image', $this->id),
            'error' => $this->error_message,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
