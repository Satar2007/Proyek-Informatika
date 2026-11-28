<?php

namespace Tests\Feature;

use App\Http\Middleware\SecurityHeaders;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class HttpSecurityHeadersTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config([
            'session.driver' => 'array',
            'security_headers.csp_report_only' => true,
            'security_headers.hsts_enabled' => false,
            'app.debug' => false,
        ]);
    }

    private function assertBaseline(TestResponse $response): void
    {
        $response->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', 'microphone=(), usb=(), magnetometer=()');
    }

    public function test_login_has_baseline_headers_and_non_enforcing_csp(): void
    {
        $response = $this->get('/login')->assertOk();
        $this->assertBaseline($response);
        $response->assertHeader('Content-Security-Policy-Report-Only')
            ->assertHeaderMissing('Content-Security-Policy')
            ->assertHeaderMissing('Strict-Transport-Security');
        $policy = $response->headers->get('Content-Security-Policy-Report-Only');
        $this->assertStringContainsString("object-src 'none'", $policy);
        $this->assertStringContainsString("frame-ancestors 'self'", $policy);
        $this->assertStringContainsString('https://app.sandbox.midtrans.com', $policy);
        $this->assertStringContainsString('https://app.midtrans.com', $policy);
        $this->assertStringNotContainsString("'unsafe-eval'", $policy);
    }

    public function test_redirect_keeps_location_and_baseline_headers(): void
    {
        $response = $this->get('/')->assertRedirect(route('login'));
        $this->assertBaseline($response);
    }

    public function test_unauthenticated_json_preserves_status_and_baseline_headers(): void
    {
        $response = $this->getJson('/smart-assistant/insights')->assertUnauthorized();
        $this->assertBaseline($response);
    }

    public function test_not_found_and_server_error_keep_baseline_headers(): void
    {
        Route::get('/__test-security-header-error', fn () => abort(500));
        $this->assertBaseline($this->get('/__test-security-header-missing')->assertNotFound());
        $this->assertBaseline($this->getJson('/__test-security-header-error')->assertStatus(500));
    }

    public function test_report_only_can_be_disabled_without_removing_baseline(): void
    {
        config(['security_headers.csp_report_only' => false]);
        $response = $this->get('/login')->assertOk();
        $this->assertBaseline($response);
        $response->assertHeaderMissing('Content-Security-Policy-Report-Only')
            ->assertHeaderMissing('Content-Security-Policy');
    }

    public function test_hsts_requires_explicit_opt_in_production_and_https(): void
    {
        $http = Request::create('http://localhost/login');
        $https = Request::create('https://localhost/login');
        $environment = app()->environment();
        try {
            app()->instance('env', 'production');
            $this->assertFalse(SecurityHeaders::apply($https, new Response())->headers->has('Strict-Transport-Security'));
            config(['security_headers.hsts_enabled' => true]);
            $this->assertFalse(SecurityHeaders::apply($http, new Response())->headers->has('Strict-Transport-Security'));
            $this->assertSame('max-age=86400', SecurityHeaders::apply($https, new Response())->headers->get('Strict-Transport-Security'));
            app()->instance('env', 'local');
            $this->assertFalse(SecurityHeaders::apply($https, new Response())->headers->has('Strict-Transport-Security'));
        } finally {
            app()->instance('env', $environment);
        }
    }

    public function test_existing_explicit_security_headers_are_preserved(): void
    {
        $response = new Response('unchanged', 202, [
            'X-Frame-Options' => 'DENY',
            'Content-Security-Policy' => "default-src 'none'",
        ]);
        $result = SecurityHeaders::apply(Request::create('http://localhost'), $response);
        $this->assertSame($response, $result);
        $this->assertSame(202, $result->getStatusCode());
        $this->assertSame('unchanged', $result->getContent());
        $this->assertSame('DENY', $result->headers->get('X-Frame-Options'));
        $this->assertSame("default-src 'none'", $result->headers->get('Content-Security-Policy'));
        $this->assertSame('nosniff', $result->headers->get('X-Content-Type-Options'));
    }
}
