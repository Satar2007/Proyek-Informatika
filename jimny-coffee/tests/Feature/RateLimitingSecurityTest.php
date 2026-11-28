<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class RateLimitingSecurityTest extends TestCase
{
    public function test_sensitive_routes_use_distinct_named_limiters(): void
    {
        $routes = app('router')->getRoutes();

        foreach ([
            'password.email' => 'forgot-password',
            'password.store' => 'reset-password',
            'password.update' => 'password-update',
            'verification.verify' => 'verification-verify',
            'verification.send' => 'verification-send',
            'kasir.checkout' => 'checkout',
            'payment.token' => 'payment-token',
            'payment.check' => 'payment-check',
            'smart-assistant.ai-chat' => 'jsa-ai',
            'smart-assistant.chat' => 'jsa-chat',
            'smart-assistant.insights' => 'jsa-insights',
            'smart-assistant.analytics' => 'jsa-analytics',
            'smart-assistant.decisions' => 'jsa-decisions',
            'smart-assistant.intelligence-360' => 'jsa-intelligence',
            'smart-assistant.simulation-v19' => 'jsa-simulation',
            'smart-assistant.owner-v20' => 'jsa-owner',
        ] as $route => $limiter) {
            $this->assertContains(
                'throttle:jimny-'.$limiter,
                $routes->getByName($route)->gatherMiddleware(),
                $route
            );
        }

        foreach (['login', 'confirm-password'] as $path) {
            $this->assertContains(
                'throttle:jimny-'.$path,
                $routes->match(Request::create('/'.$path, 'POST'))->gatherMiddleware()
            );
        }

        $webhook = $routes->getByName('midtrans.notification')->gatherMiddleware();

        $this->assertFalse(collect($webhook)->contains(
            fn ($middleware) => is_string($middleware) && str_starts_with($middleware, 'throttle:')
        ));
    }

    public function test_login_ip_budget_covers_multiple_invalid_email_values(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1']);

        for ($i = 0; $i < 30; $i++) {
            $this->postJson('/login', ['email' => 'invalid-'.$i])
                ->assertUnprocessable();
        }

        $this->postJson('/login', ['email' => 'another-invalid'])
            ->assertStatus(429)
            ->assertHeader('Retry-After');

        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.2'])
            ->postJson('/login', ['email' => 'another-invalid'])
            ->assertUnprocessable();
    }

    public function test_forgot_password_has_email_ip_and_aggregate_ip_budgets(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1']);

        for ($i = 0; $i < 3; $i++) {
            // Invalid addresses never reach the password broker or mailer.
            $this->postJson('/forgot-password', ['email' => 'invalid'])
                ->assertUnprocessable();
        }

        $this->postJson('/forgot-password', ['email' => 'INVALID'])
            ->assertStatus(429)
            ->assertHeader('Retry-After');

        // The aggregate IP budget may also count the blocked request.
        for ($i = 0; $i < 6; $i++) {
            $this->postJson('/forgot-password', ['email' => 'invalid-'.$i])
                ->assertUnprocessable();
        }

        // Exhaustion is guaranteed within two more distinct attempts.
        $statuses = [];
        for ($i = 6; $i < 8; $i++) {
            $statuses[] = $this->postJson('/forgot-password', ['email' => 'invalid-'.$i])
                ->getStatusCode();
        }

        $this->assertContains($statuses[0], [422, 429]);
        $this->assertSame(429, $statuses[1]);

        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.2'])
            ->postJson('/forgot-password', ['email' => 'invalid'])
            ->assertUnprocessable();
    }

    public function test_reset_submission_is_separate_from_reset_link_requests(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/reset-password', [])->assertUnprocessable();
        }

        $this->postJson('/reset-password', [])->assertStatus(429);

        $this->postJson('/forgot-password', ['email' => 'invalid'])
            ->assertUnprocessable();
    }

    public function test_ai_budget_is_separate_from_payment_and_other_users(): void
    {
        // Test-only routes use the same named middleware as the real routes.
        // They deliberately never invoke Ollama, checkout or Midtrans.
        foreach (['jsa-ai', 'payment-token', 'payment-check', 'checkout'] as $name) {
            Route::get('/__rate-limit-test/'.$name, fn () => response()->noContent())
                ->middleware(['web', 'auth', 'throttle:jimny-'.$name]);
        }

        $first = new User;
        $first->forceFill(['id' => 101, 'role' => 'admin']);
        $second = new User;
        $second->forceFill(['id' => 102, 'role' => 'admin']);

        $this->actingAs($first);

        for ($i = 0; $i < 12; $i++) {
            $this->getJson('/__rate-limit-test/jsa-ai')->assertNoContent();
        }

        $this->getJson('/__rate-limit-test/jsa-ai')
            ->assertStatus(429)
            ->assertHeader('Retry-After');

        $this->getJson('/__rate-limit-test/payment-token')
            ->assertNoContent()
            ->assertHeader('X-RateLimit-Limit', '10');

        $this->getJson('/__rate-limit-test/payment-check')
            ->assertNoContent()
            ->assertHeader('X-RateLimit-Limit', '60');

        $this->getJson('/__rate-limit-test/checkout')
            ->assertNoContent()
            ->assertHeader('X-RateLimit-Limit', '15');

        $this->actingAs($second)
            ->getJson('/__rate-limit-test/jsa-ai')
            ->assertNoContent();
    }

    public function test_rate_limit_recovers_after_window_expires(): void
    {
        Route::get('/__rate-limit-test/token', fn () => response()->noContent())
            ->middleware(['web', 'auth', 'throttle:jimny-payment-token']);

        $user = new User;
        $user->forceFill(['id' => 103, 'role' => 'kasir']);
        $this->actingAs($user);

        for ($i = 0; $i < 10; $i++) {
            $this->getJson('/__rate-limit-test/token')->assertNoContent();
        }

        $this->getJson('/__rate-limit-test/token')->assertStatus(429);

        $this->travel(61)->seconds();

        try {
            $this->getJson('/__rate-limit-test/token')->assertNoContent();
        } finally {
            $this->travelBack();
        }
    }
}
