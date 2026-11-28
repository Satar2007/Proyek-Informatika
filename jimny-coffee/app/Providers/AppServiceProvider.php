<?php

namespace App\Providers;

use App\Models\Menu;
use App\Observers\MenuObserver;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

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
        Menu::observe(MenuObserver::class);

        // Keep the existing per-email/IP failed-login guard in LoginRequest.
        // This additional request budget also covers changing email addresses.
        RateLimiter::for('jimny-login', static fn (Request $request) =>
            Limit::perMinute(30)->by('ip:'.$request->ip())
        );

        RateLimiter::for('jimny-forgot-password', static function (Request $request): array {
            $input = $request->input('email');
            $email = is_string($input) ? Str::lower(trim($input)) : '';

            return [
                Limit::perMinute(10)->by('ip:'.$request->ip()),
                Limit::perMinute(3)->by('email-ip:'.hash('sha256', $email).'|'.$request->ip()),
            ];
        });

        RateLimiter::for('jimny-reset-password', static fn (Request $request) =>
            Limit::perMinute(10)->by('ip:'.$request->ip())
        );

        // Distinct limiter names isolate budgets between POS, payments and JSA.
        // Existing payment, AI and verification limits are preserved.
        foreach ([
            'jimny-verification-verify' => 6,
            'jimny-verification-send' => 6,
            'jimny-confirm-password' => 10,
            'jimny-password-update' => 10,
            'jimny-checkout' => 15,
            'jimny-payment-token' => 10,
            'jimny-payment-check' => 60,
            'jimny-jsa-ai' => 12,
            'jimny-jsa-chat' => 30,
            'jimny-jsa-insights' => 60,
            'jimny-jsa-analytics' => 30,
            'jimny-jsa-decisions' => 30,
            'jimny-jsa-intelligence' => 30,
            'jimny-jsa-simulation' => 30,
            'jimny-jsa-owner' => 60,
        ] as $name => $max) {
            RateLimiter::for($name, static fn (Request $request) =>
                Limit::perMinute($max)->by(
                    $request->user()
                        ? 'user:'.$request->user()->getAuthIdentifier()
                        : 'ip:'.$request->ip()
                )
            );
        }
    }
}
