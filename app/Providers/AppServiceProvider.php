<?php

namespace App\Providers;

use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureGenerationLimits();
    }

    /**
     * Pixelforge allows 500 generations a day for the whole account. These
     * limits stop one visitor, or many, from using all of them.
     */
    protected function configureGenerationLimits(): void
    {
        RateLimiter::for('generations', function (Request $request) {
            $user = $request->user()?->id;
            $refuse = fn (string $message) => fn () => throw ValidationException::withMessages(['prompt' => $message]);

            return [
                Limit::perMinute(6)->by("minute:{$user}")
                    ->response($refuse('That was a lot of images at once. Please wait a minute.')),
                Limit::perDay(40)->by("day:{$user}")
                    ->response($refuse('You have reached your limit of 40 images a day.')),
                Limit::perDay(300)->by('everyone')
                    ->response($refuse('This demo has reached its limit for today. Please try again tomorrow.')),
            ];
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
