<?php

namespace Tests\Unit;

use App\Support\SecurityEvent;
use App\Support\SecurityEventLogger;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use PHPUnit\Framework\TestCase;

/** Pure filesystem tests: no Laravel application boot, MySQL or external services. */
final class SecurityEventLoggerTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'jimny-security-test-'.bin2hex(random_bytes(12));
        self::assertTrue(mkdir($this->directory, 0700));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory.DIRECTORY_SEPARATOR.'*') ?: [] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        rmdir($this->directory);
        parent::tearDown();
    }

    private function logger(string $key = 'unit-test-key-only'): SecurityEventLogger
    {
        return new SecurityEventLogger($this->directory.DIRECTORY_SEPARATOR.'security.log', 30, $key);
    }

    private function entries(): array
    {
        $files = glob($this->directory.DIRECTORY_SEPARATOR.'security-*.log') ?: [];
        self::assertCount(1, $files);
        $lines = file($files[0], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        self::assertIsArray($lines);

        return array_map(static fn (string $line) => json_decode($line, true, 512, JSON_THROW_ON_ERROR), $lines);
    }

    public function test_fixed_event_and_minimal_context_are_written_as_json(): void
    {
        $request = Request::create('/login', 'POST', [], [], [], ['REMOTE_ADDR' => '192.0.2.10']);
        $route = (new Route(['POST'], 'login', static fn () => null))->name('login');
        $request->setRouteResolver(static fn () => $route);

        self::assertTrue($this->logger()->write(SecurityEvent::LoginSucceeded, $request, 7, 'owner'));
        [$entry] = $this->entries();
        self::assertSame('security', $entry['channel']);
        self::assertSame('auth.login_succeeded', $entry['message']);
        self::assertSame('INFO', $entry['level_name']);
        self::assertSame([
            'schema_version' => 1,
            'actor_id' => 7,
            'actor_role' => 'owner',
            'method' => 'POST',
            'route' => 'login',
            'ip_hash' => hash_hmac('sha256', 'jimny-security-ip:v1:'.inet_pton('192.0.2.10'), 'unit-test-key-only'),
        ], $entry['context']);
    }

    public function test_request_secrets_and_invalid_actor_metadata_are_not_logged(): void
    {
        $request = Request::create('/secret-path?token=QUERY_SENTINEL', 'POST', [
            'email' => 'private@example.test',
            'password' => 'PASSWORD_SENTINEL',
            'message' => "PROMPT_SENTINEL\nFAKE_LOG",
            'signature_key' => 'SIGNATURE_SENTINEL',
            '_token' => 'CSRF_SENTINEL',
        ], ['session' => 'COOKIE_SENTINEL'], [], [
            'REMOTE_ADDR' => '192.0.2.10',
            'HTTP_AUTHORIZATION' => 'Bearer AUTH_SENTINEL',
        ]);
        self::assertTrue($this->logger()->write(SecurityEvent::LoginFailed, $request, -1, 'ROLE_SENTINEL'));
        [$entry] = $this->entries();
        self::assertSame('WARNING', $entry['level_name']);
        self::assertSame(['schema_version', 'method', 'ip_hash'], array_keys($entry['context']));
        $encoded = json_encode($entry, JSON_THROW_ON_ERROR);
        foreach (['SENTINEL', 'private@example.test', '192.0.2.10', 'secret-path', 'FAKE_LOG', 'unit-test-key-only'] as $secret) {
            self::assertStringNotContainsString($secret, $encoded);
        }
    }

    public function test_ip_pseudonyms_are_stable_keyed_and_omitted_without_key(): void
    {
        $request = Request::create('/login', 'POST', [], [], [], ['REMOTE_ADDR' => '2001:db8::1']);
        $other = Request::create('/login', 'POST', [], [], [], ['REMOTE_ADDR' => '2001:0db8:0:0:0:0:0:1']);
        self::assertTrue($this->logger()->write(SecurityEvent::LoginFailed, $request));
        self::assertTrue($this->logger()->write(SecurityEvent::LoginFailed, $other));
        self::assertTrue($this->logger('other-key')->write(SecurityEvent::LoginFailed, $request));
        self::assertTrue($this->logger('')->write(SecurityEvent::LoginFailed, $request));
        [$one, $two, $three, $four] = $this->entries();
        self::assertSame($one['context']['ip_hash'], $two['context']['ip_hash']);
        self::assertNotSame($one['context']['ip_hash'], $three['context']['ip_hash']);
        self::assertArrayNotHasKey('ip_hash', $four['context']);
    }

    public function test_unwritable_sink_does_not_throw(): void
    {
        $blocker = $this->directory.DIRECTORY_SEPARATOR.'not-a-directory';
        self::assertNotFalse(file_put_contents($blocker, 'test'));
        $logger = new SecurityEventLogger($blocker.DIRECTORY_SEPARATOR.'security.log', 30, 'key');
        self::assertFalse($logger->write(SecurityEvent::AccessDenied));
    }

    public function test_error_event_without_request_has_no_sensitive_context(): void
    {
        self::assertTrue($this->logger()->write(SecurityEvent::AiGuardUnavailable));
        [$entry] = $this->entries();
        self::assertSame('ERROR', $entry['level_name']);
        self::assertSame('jsa.guard_unavailable', $entry['message']);
        self::assertSame(['schema_version' => 1], $entry['context']);
    }
}
