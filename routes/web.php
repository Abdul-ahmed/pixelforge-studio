<?php

use App\Http\Controllers\EstimateController;
use App\Http\Controllers\GenerationController;
use App\Http\Controllers\PixelforgeWebhookController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::middleware('auth')->group(function () {
    // Named "dashboard" because the starter kit sends people there after login.
    Route::get('dashboard', [GenerationController::class, 'create'])->name('dashboard');

    Route::get('generations', [GenerationController::class, 'index'])->name('generations.index');
    Route::post('generations', [GenerationController::class, 'store'])
        ->middleware('throttle:generations')
        ->name('generations.store');
    Route::get('generations/estimate', EstimateController::class)
        ->middleware('throttle:120,1')
        ->name('generations.estimate');
    Route::get('generations/{generation}/image', [GenerationController::class, 'image'])->name('generations.image');
});

// Called by Pixelforge, so no session or CSRF token. The signature is the authentication.
Route::post('webhooks/pixelforge', PixelforgeWebhookController::class)
    ->withoutMiddleware('web')
    ->name('webhooks.pixelforge');

require __DIR__.'/settings.php';
