<?php

namespace App\Models;

use App\Enums\GenerationStatus;
use Carbon\CarbonImmutable;
use Database\Factories\GenerationFactory;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One image request. One row is at most one charge.
 *
 * @property string $id
 * @property int $user_id
 * @property string $idempotency_key
 * @property string|null $provider_id
 * @property string $prompt
 * @property string $size
 * @property string $quality
 * @property list<string> $reference_images
 * @property GenerationStatus $status
 * @property int $submit_attempts
 * @property CarbonImmutable|null $submitted_at
 * @property int $estimate_low
 * @property int $estimate_high
 * @property int $estimate_max
 * @property int|null $provider_cost
 * @property int|null $user_cost
 * @property array<string, int>|null $usage
 * @property array<string, string>|null $rates
 * @property string|null $image_path
 * @property string|null $error_code
 * @property string|null $error_message
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Unguarded]
class Generation extends Model
{
    /** @use HasFactory<GenerationFactory> */
    use HasFactory, HasUlids;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'reference_images' => 'array',
            'status' => GenerationStatus::class,
            'submit_attempts' => 'integer',
            'submitted_at' => 'immutable_datetime',
            'estimate_low' => 'integer',
            'estimate_high' => 'integer',
            'estimate_max' => 'integer',
            'provider_cost' => 'integer',
            'user_cost' => 'integer',
            'usage' => 'array',
            'rates' => 'array',
            'completed_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @param Builder<self> $query */
    public function scopeActive(Builder $query): void
    {
        $query->whereIn('status', GenerationStatus::active());
    }
}
