<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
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
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
        $this->throttleRegistration();
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::createUsersUsing(CreateNewUser::class);
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/Login', [
            'canResetPassword' => Features::enabled(Features::resetPasswords()) && $this->sendsEmail(),
            'status' => $request->session()->get('status'),
        ]));

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/ResetPassword', [
            'email' => $request->email,
            'token' => $request->route('token'),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::requestPasswordResetLinkView(function (Request $request) {
            abort_unless($this->sendsEmail(), 404);

            return Inertia::render('auth/ForgotPassword', [
                'status' => $request->session()->get('status'),
            ]);
        });

        Fortify::registerView(fn () => Inertia::render('auth/Register', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/ConfirmPassword'));
    }

    /**
     * The "log" mailer only writes to a file, so a reset link would never arrive.
     */
    private function sendsEmail(): bool
    {
        return config('mail.default') !== 'log';
    }

    /**
     * Fortify has no limiter setting for its registration route, so add one.
     */
    private function throttleRegistration(): void
    {
        RateLimiter::for('registration', function (Request $request) {
            $refuse = fn (string $message) => fn () => throw ValidationException::withMessages(['email' => $message]);

            return [
                Limit::perMinute(10)->by('attempt:'.$request->ip())
                    ->response($refuse('Too many attempts. Please wait a minute.')),
                // Signing up logs you in, so this counts new accounts and not typing mistakes.
                Limit::perDay(3)->by('account:'.$request->ip())
                    ->after(fn () => $request->user() !== null)
                    ->response($refuse('Too many new accounts from your network today. Please try again tomorrow.')),
            ];
        });

        $this->app->booted(function () {
            // Routes are only indexed by name after boot, so do it now.
            Route::getRoutes()->refreshNameLookups();
            Route::getRoutes()->getByName('register.store')?->middleware('throttle:registration');
        });
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

    }
}
