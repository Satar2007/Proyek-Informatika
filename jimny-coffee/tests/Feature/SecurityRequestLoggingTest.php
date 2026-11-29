<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class SecurityRequestLoggingTest extends TestCase
{
    use RefreshDatabase;

    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'jimny-security-http-'.bin2hex(random_bytes(12));
        self::assertTrue(mkdir($this->directory, 0700));
        config(['security_events.path' => $this->directory.DIRECTORY_SEPARATOR.'security.log']);
    }

    protected function tearDown(): void
    {
        if (isset($this->directory)) {
            foreach (glob($this->directory.DIRECTORY_SEPARATOR.'*') ?: [] as $file) {
                if (is_file($file)) { unlink($file); }
            }
            rmdir($this->directory);
        }
        parent::tearDown();
    }

    private function entries(): array
    {
        $files = glob($this->directory.DIRECTORY_SEPARATOR.'security-*.log') ?: [];
        self::assertCount(1, $files);
        return array_map(static fn (string $line) => json_decode($line, true, 512, JSON_THROW_ON_ERROR),
            file($files[0], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
    }

    public function test_login_and_logout_record_only_authenticated_identity(): void
    {
        $user = User::factory()->create(['role' => 'kasir', 'email' => 'private-login@example.test']);
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('kasir.index', absolute: false));
        $this->assertAuthenticatedAs($user);
        $this->post('/logout')->assertRedirect(route('login', absolute: false));
        $this->assertGuest();
        $entries = $this->entries();
        self::assertSame(['auth.login_succeeded', 'auth.logout'], array_column($entries, 'message'));
        foreach ($entries as $entry) {
            self::assertSame((int) $user->id, $entry['context']['actor_id']);
            self::assertSame('kasir', $entry['context']['actor_role']);
        }
        self::assertSame('login.submit', $entries[0]['context']['route']);
        self::assertSame('logout', $entries[1]['context']['route']);
        self::assertStringNotContainsString($user->email, json_encode($entries));
    }

    public function test_failed_credentials_and_lockout_are_distinct_without_secrets(): void
    {
        $user = User::factory()->create(['role' => 'owner', 'email' => 'private-failure@example.test']);
        for ($i = 0; $i < 6; $i++) {
            $this->postJson('/login', ['email' => $user->email, 'password' => 'PASSWORD_SENTINEL'])
                ->assertUnprocessable();
        }
        $this->assertGuest();
        $entries = $this->entries();
        self::assertSame([...array_fill(0, 5, 'auth.login_failed'), 'auth.lockout'], array_column($entries, 'message'));
        foreach ($entries as $entry) {
            self::assertArrayNotHasKey('actor_id', $entry['context']);
        }
        $raw = json_encode($entries);
        self::assertStringNotContainsString('PASSWORD_SENTINEL', $raw);
        self::assertStringNotContainsString($user->email, $raw);
    }

    public function test_role_denial_keeps_status_and_headers(): void
    {
        $user = User::factory()->create(['role' => 'kasir']);
        $this->actingAs($user)->getJson('/owner/dashboard?token=QUERY_SENTINEL')
            ->assertForbidden()->assertHeader('X-Content-Type-Options', 'nosniff');
        [$entry] = $this->entries();
        self::assertSame('access.denied', $entry['message']);
        self::assertSame((int) $user->id, $entry['context']['actor_id']);
        self::assertStringNotContainsString('QUERY_SENTINEL', json_encode($entry));
    }

    public function test_csrf_rejection_does_not_record_body(): void
    {
        $this->app->bind(PreventRequestForgery::class, SecurityLoggingEnforcedForgery::class);
        $this->postJson('/login', ['email' => 'private-csrf@example.test', 'password' => 'CSRF_PASSWORD_SENTINEL'])
            ->assertStatus(419)->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertGuest();
        $entries = $this->entries();
        self::assertSame(['request.csrf_rejected'], array_column($entries, 'message'));
        self::assertStringNotContainsString('SENTINEL', json_encode($entries));
    }

    public function test_named_rate_limit_records_only_rejection(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->postJson('/login', ['email' => 'invalid-'.$i])->assertUnprocessable();
        }
        $this->postJson('/login', ['email' => 'invalid-last'])
            ->assertStatus(429)->assertHeader('Retry-After');
        $entries = $this->entries();
        self::assertSame(['request.rate_limited'], array_column($entries, 'message'));
        self::assertSame('login.submit', $entries[0]['context']['route']);
    }

    public function test_unwritable_log_does_not_change_access_denial(): void
    {
        $blocker = $this->directory.DIRECTORY_SEPARATOR.'blocker';
        file_put_contents($blocker, 'test');
        config(['security_events.path' => $blocker.DIRECTORY_SEPARATOR.'security.log']);
        $this->actingAs(User::factory()->create(['role' => 'kasir']))
            ->getJson('/owner/dashboard')->assertForbidden();
    }
}

class SecurityLoggingEnforcedForgery extends PreventRequestForgery
{
    protected function runningUnitTests()
    {
        return false;
    }
}
