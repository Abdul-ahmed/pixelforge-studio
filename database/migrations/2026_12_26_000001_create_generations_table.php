<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('generations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('idempotency_key')->unique();
            $table->string('provider_id')->nullable()->unique();

            $table->text('prompt');
            $table->string('size', 20);
            $table->string('quality', 10);
            $table->json('reference_images');

            $table->string('status', 20)->default('queued');
            $table->unsignedSmallInteger('submit_attempts')->default(0);
            $table->timestamp('submitted_at')->nullable();

            // Money is in integer nanodollars. Estimates are user prices, markup included.
            $table->unsignedBigInteger('estimate_low');
            $table->unsignedBigInteger('estimate_high');
            $table->unsignedBigInteger('estimate_max');
            $table->unsignedBigInteger('provider_cost')->nullable();
            $table->unsignedBigInteger('user_cost')->nullable();
            $table->json('usage')->nullable();
            $table->json('rates')->nullable();

            $table->string('image_path')->nullable();
            $table->string('error_code')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index(['status', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('generations');
    }
};
