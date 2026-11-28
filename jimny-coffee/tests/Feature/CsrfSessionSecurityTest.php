<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\EncryptedStore;
use Illuminate\Session\SessionManager;
use Tests\TestCase;

class CsrfSessionSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Laravel normally skips request forgery checks during tests.
        // Override only that shortcut, retaining the actual middleware logic.
        $this->app->bind(PreventRequestForgery::class, EnforcedRequestForgeryForTest::class);
    }

    private function credentials(User $user): array
    {
        return ['email' => $user->email, 'password' => 'password'];
    }

    public function test_login_without_token_or_origin_is_rejected(): void
    {
        $user = User::factory()->create(['role' => 'kasir']);

        $this->post('/login', $this->credentials($user))->assertStatus(419);
        $this->assertGuest();
    }

    public function test_cross_site_login_with_wrong_token_is_rejected(): void
    {
        $user = User::factory()->create(['role' => 'kasir']);

        $this->withSession(['_token' => 'valid-test-token'])
            ->withHeader('Sec-Fetch-Site', 'cross-site')
            ->post('/login', $this->credentials($user) + ['_token' => 'incorrect'])
            ->assertStatus(419);
        $this->assertGuest();
    }

    public function test_same_site_without_token_is_not_implicitly_trusted(): void
    {
        $user = User::factory()->create(['role' => 'kasir']);

        $this->withHeader('Sec-Fetch-Site', 'same-site')
            ->post('/login', $this->credentials($user))->assertStatus(419);
        $this->assertGuest();
    }

    public function test_same_origin_is_accepted_by_laravel_request_forgery_policy(): void
    {
        $user = User::factory()->create(['role' => 'kasir']);

        $this->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post('/login', $this->credentials($user))
            ->assertRedirect(route('kasir.index', absolute: false));
        $this->assertAuthenticatedAs($user);
    }

    public function test_valid_form_token_login_and_logout_rotate_session_and_destroy_old_storage(): void
    {
        $user = User::factory()->create(['role' => 'kasir']);
        $this->get('/login')->assertOk();

        $session = $this->app['session']->driver();
        $handler = $session->getHandler();
        $guestId = $session->getId();
        $guestToken = $session->token();
        $this->assertNotEmpty($handler->read($guestId));
        $this->assertNotEmpty($guestToken);

        $this->withCookie(config('session.cookie'), $guestId)
            ->post('/login', $this->credentials($user) + ['_token' => $guestToken])
            ->assertRedirect(route('kasir.index', absolute: false));
        $this->assertAuthenticatedAs($user);

        $authenticatedId = $session->getId();
        $authenticatedToken = $session->token();
        $this->assertNotSame($guestId, $authenticatedId);
        $this->assertNotSame($guestToken, $authenticatedToken);
        $this->assertEmpty($handler->read($guestId));
        $this->assertNotEmpty($handler->read($authenticatedId));

        $this->withCookie(config('session.cookie'), $authenticatedId)
            ->post('/logout', ['_token' => $authenticatedToken])
            ->assertRedirect(route('login', absolute: false));
        $this->assertGuest();
        $this->assertNotSame($authenticatedId, $session->getId());
        $this->assertNotSame($authenticatedToken, $session->token());
        $this->assertEmpty($handler->read($authenticatedId));
    }

    public function test_logout_without_token_does_not_log_user_out(): void
    {
        $user = User::factory()->create(['role' => 'kasir']);

        $this->actingAs($user)->post('/logout')->assertStatus(419);
        $this->assertAuthenticatedAs($user);
    }

    public function test_invalid_token_cannot_create_an_admin_managed_account(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->withSession(['_token' => 'valid-test-token'])
            ->withHeader('X-CSRF-TOKEN', 'incorrect')
            ->post(route('admin.akun.store'), [
                'name' => 'CSRF Test Owner',
                'email' => 'csrf-owner@example.test',
                'password' => 'TestOnlyPassword123!',
                'role' => 'owner',
            ])->assertStatus(419);

        $this->assertDatabaseMissing('users', ['email' => 'csrf-owner@example.test']);
        $this->assertDatabaseCount('user_role_audits', 0);
    }

    public function test_valid_header_token_allows_authorized_account_creation(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->withSession(['_token' => 'valid-test-token'])
            ->withHeader('X-CSRF-TOKEN', 'valid-test-token')
            ->post(route('admin.akun.store'), [
                'name' => 'CSRF Test Owner',
                'email' => 'csrf-owner@example.test',
                'password' => 'TestOnlyPassword123!',
                'role' => 'owner',
            ])->assertSessionHas('success');

        $this->assertDatabaseHas('users', ['email' => 'csrf-owner@example.test', 'role' => 'owner']);
    }

    public function test_webhook_without_csrf_token_still_rejects_invalid_signature(): void
    {
        config(['midtrans.signature_secret_key' => 'test-only-signature-secret']);

        $this->postJson(route('midtrans.notification'), [
            'order_id' => 'CSRF-TEST-NOT-REAL',
            'status_code' => '200',
            'gross_amount' => '10000.00',
            'signature_key' => str_repeat('0', 128),
        ])->assertForbidden()->assertJsonPath('received', false);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_session_cookie_security_flags_are_applied(): void
    {
        config(['session.secure' => true, 'session.http_only' => true, 'session.same_site' => 'lax']);

        $response = $this->get('/login')->assertOk();
        $cookie = $response->getCookie(config('session.cookie'), false);
        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isSecure());
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', $cookie->getSameSite());
    }

    public function test_local_http_session_cookie_can_remain_non_secure(): void
    {
        config(['session.secure' => false, 'session.http_only' => true, 'session.same_site' => 'lax']);

        $response = $this->get('/login')->assertOk();
        $cookie = $response->getCookie(config('session.cookie'), false);
        $this->assertNotNull($cookie);
        $this->assertFalse($cookie->isSecure());
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', $cookie->getSameSite());
    }

    public function test_encrypted_session_store_hides_payload_and_reads_it_back(): void
    {
        config(['session.driver' => 'array', 'session.encrypt' => true]);
        $session = (new SessionManager($this->app))->driver();
        $this->assertInstanceOf(EncryptedStore::class, $session);

        $session->start();
        $session->put('security_probe', 'private-test-marker');
        $session->save();

        $raw = $session->getHandler()->read($session->getId());
        $this->assertNotEmpty($raw);
        $this->assertStringNotContainsString('private-test-marker', $raw);

        $session->flush();
        $session->start();
        $this->assertSame('private-test-marker', $session->get('security_probe'));
    }
}

class EnforcedRequestForgeryForTest extends PreventRequestForgery
{
    protected function runningUnitTests()
    {
        return false;
    }
}
