<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\JimnyOwnerV20Service;
use App\Services\JsaInferenceGuard;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class SecurityPaymentAiLoggingTest extends TestCase
{
    private string $directory;
    private const ROUTE = '/smart-assistant/ai-chat';
    private const URL = 'http://127.0.0.1:11434/api/chat';

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'jimny-security-payment-ai-'.bin2hex(random_bytes(12));
        self::assertTrue(mkdir($this->directory, 0700));
        config(['security_events.path' => $this->directory.DIRECTORY_SEPARATOR.'security.log']);
        Http::preventStrayRequests();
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

    private function entries(array $expected): array
    {
        $files = glob($this->directory.DIRECTORY_SEPARATOR.'security-*.log') ?: [];
        self::assertCount(1, $files);
        $raw = file_get_contents($files[0]);
        self::assertStringNotContainsString('SENTINEL', $raw);
        $entries = array_map(static fn (string $line) => json_decode($line, true, 512, JSON_THROW_ON_ERROR),
            file($files[0], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
        self::assertSame($expected, array_column($entries, 'message'));
        return $entries;
    }

    private function asRole(string $role): void
    {
        $user = new User;
        $user->forceFill(['id' => 801, 'role' => $role]);
        $this->actingAs($user);
    }

    private function mockSnapshot(): void
    {
        $snapshot = [
            'current' => ['from' => '2026-10-01', 'through' => '2026-10-07', 'sales_rp' => 100, 'transactions' => 2],
            'actions' => [['title' => 'Review', 'action' => 'Check']],
        ];
        $this->mock(JimnyOwnerV20Service::class, function ($mock) use ($snapshot) {
            $mock->shouldReceive('snapshot')->andReturn($snapshot);
            $mock->shouldReceive('facts')->with($snapshot)->andReturn(['private' => 'FACT_SENTINEL']);
        });
    }

    private function streamText($response): string
    {
        $response->assertOk();
        ob_start();
        ob_start();
        try {
            $response->baseResponse->sendContent();
        } finally {
            $inner = ob_get_clean();
            $outer = ob_get_clean();
        }
        return $outer.$inner;
    }

    public function test_webhook_rejections_are_logged_without_payload(): void
    {
        Http::fake();
        $payload = ['order_id' => 'ORDER_SENTINEL', 'status_code' => '200',
            'gross_amount' => '10000', 'signature_key' => 'SIGNATURE_SENTINEL'];
        $this->postJson('/midtrans/notification', ['order_id' => 'ORDER_SENTINEL'])->assertUnprocessable();
        config(['midtrans.signature_secret_key' => '']);
        $this->postJson('/midtrans/notification', $payload)->assertStatus(500);
        config(['midtrans.signature_secret_key' => 'SECRET_SENTINEL']);
        $this->postJson('/midtrans/notification', $payload)->assertForbidden();
        $entries = $this->entries(['payment.webhook_incomplete', 'payment.webhook_config_missing', 'payment.webhook_invalid_signature']);
        foreach ($entries as $entry) {
            self::assertArrayNotHasKey('actor_id', $entry['context']);
        }
        Http::assertNothingSent();
    }

    public function test_simulation_denial_and_busy_events_do_not_duplicate(): void
    {
        Http::fake();
        $this->mockSnapshot();
        $this->asRole('kasir');
        $this->postJson(self::ROUTE, ['message' => 'PROMPT_SENTINEL', 'simulation_mode' => true])->assertForbidden();
        $lock = JsaInferenceGuard::acquire();
        self::assertNotNull($lock);
        try {
            $this->asRole('owner');
            $this->postJson(self::ROUTE, ['message' => 'Halo'])->assertStatus(429)->assertHeader('Retry-After', '5');
            $this->asRole('kasir');
            self::assertStringContainsString('sedang sibuk', $this->streamText($this->postJson(self::ROUTE, ['message' => 'Halo!'])));
            Http::assertNothingSent();
        } finally {
            JsaInferenceGuard::release($lock);
        }
        $entries = $this->entries(['access.denied', 'jsa.inference_busy', 'jsa.inference_busy']);
        self::assertSame(['kasir', 'owner', 'kasir'], array_map(static fn ($entry) => $entry['context']['actor_role'], $entries));
    }

    public function test_owner_failure_and_truncation_keep_response_contract(): void
    {
        $this->asRole('owner');
        $this->mockSnapshot();
        Http::fake([self::URL => Http::sequence()->push(['error' => 'UPSTREAM_SENTINEL'], 503)
            ->push(['message' => ['content' => 'ANSWER_SENTINEL'], 'done_reason' => 'length'])]);
        $this->postJson(self::ROUTE, ['message' => 'PROMPT_SENTINEL'])->assertOk()->assertJsonPath('fallback', true);
        $this->postJson(self::ROUTE, ['message' => 'PROMPT_SENTINEL'])->assertOk()->assertJsonPath('fallback', false)
            ->assertJsonPath('answer_verified', false);
        $this->entries(['jsa.response_failed', 'jsa.response_truncated']);
        Http::assertSentCount(2);
    }

    public function test_cashier_incomplete_and_truncated_streams_are_logged(): void
    {
        $this->asRole('kasir');
        $partial = "{\"message\":{\"content\":\"ANSWER_SENTINEL\"},\"done\":false}\n";
        Http::fake([self::URL => Http::sequence()->push($partial)
            ->push($partial."{\"done\":true,\"done_reason\":\"length\"}\n")]);
        for ($i = 0; $i < 2; $i++) {
            $stream = $this->streamText($this->postJson(self::ROUTE, ['message' => 'Halo!']));
            self::assertStringContainsString('"type":"error"', $stream);
            self::assertStringNotContainsString('"type":"done"', $stream);
        }
        $this->entries(['jsa.response_failed', 'jsa.response_truncated']);
    }

    public function test_unavailable_guard_keeps_503_without_http(): void
    {
        $this->asRole('owner');
        $this->mockSnapshot();
        Http::fake();
        config(['cache.default' => 'failover']);
        $this->postJson(self::ROUTE, ['message' => 'Halo'])->assertStatus(503)->assertJsonPath('code', 'ai_guard_unavailable');
        $this->entries(['jsa.guard_unavailable']);
        Http::assertNothingSent();
    }
}
