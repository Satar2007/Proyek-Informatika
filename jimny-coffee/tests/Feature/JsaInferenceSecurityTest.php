<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\JimnyOwnerV20Service;
use App\Services\JsaInferenceGuard;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class JsaInferenceSecurityTest extends TestCase
{
    private const URL = 'http://127.0.0.1:11434/api/chat';
    private const ROUTE = '/smart-assistant/ai-chat';

    private function asRole(string $role, int $id = 801): void
    {
        $user = new User;
        $user->forceFill(['id' => $id, 'role' => $role]);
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
            $mock->shouldReceive('facts')->with($snapshot)->andReturn(['sales_rp' => 100]);
        });
    }

    private function assertLeaseAvailable(): void
    {
        $lock = JsaInferenceGuard::acquire();
        $this->assertNotNull($lock);
        JsaInferenceGuard::release($lock);
    }

    private function streamText($response): string
    {
        $response->assertOk();
        $this->assertInstanceOf(\Symfony\Component\HttpFoundation\StreamedResponse::class, $response->baseResponse);
        // The production emitter flushes its inner buffer. Capture in an outer buffer.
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

    public function test_shared_lease_rejects_owner_and_cashier_without_ollama(): void
    {
        Http::preventStrayRequests();
        Http::fake();
        $this->mockSnapshot();
        $lock = JsaInferenceGuard::acquire();
        $this->assertNotNull($lock);
        try {
            $this->asRole('owner');
            $this->postJson(self::ROUTE, ['message' => 'Halo'])->assertStatus(429)
                ->assertHeader('Retry-After', '5')->assertJsonPath('code', 'ai_busy');
            $this->asRole('kasir', 802);
            $stream = $this->streamText($this->postJson(self::ROUTE, ['message' => 'Halo!']));
            $this->assertStringContainsString('sedang sibuk', $stream);
            $this->assertStringNotContainsString('"type":"done"', $stream);
            $this->assertNull(JsaInferenceGuard::acquire());
            Http::assertNothingSent();
        } finally {
            JsaInferenceGuard::release($lock);
        }
        $this->assertLeaseAvailable();
    }

    public function test_owner_holds_lease_during_http_and_releases_after_success(): void
    {
        $this->asRole('owner');
        $this->mockSnapshot();
        $held = false;
        Http::preventStrayRequests();
        Http::fake([self::URL => function () use (&$held) {
            $other = JsaInferenceGuard::acquire();
            $held = $other === null;
            if ($other !== null) { JsaInferenceGuard::release($other); }
            return Http::response(['message' => ['content' => 'Jawaban AI.']]);
        }]);
        $this->postJson(self::ROUTE, ['message' => 'Halo'])->assertOk()->assertJsonPath('fallback', false);
        $this->assertTrue($held);
        $this->assertLeaseAvailable();
    }

    public function test_owner_releases_lease_after_failed_or_oversized_response(): void
    {
        $this->asRole('admin');
        $this->mockSnapshot();
        Http::preventStrayRequests();
        Http::fake([self::URL => Http::sequence()->push([], 503)->push(['message' => ['content' => str_repeat('a', JsaInferenceGuard::MAX_RESPONSE_BYTES + 1)]])]);
        for ($i = 0; $i < 2; $i++) {
            $this->postJson(self::ROUTE, ['message' => 'Halo'])->assertOk()->assertJsonPath('fallback', true);
            $this->assertLeaseAvailable();
        }
        Http::assertSentCount(2);
    }

    public function test_cashier_stream_holds_lease_and_requires_terminal_event(): void
    {
        $this->asRole('kasir');
        $held = [];
        Http::preventStrayRequests();
        Http::fake([self::URL => function () use (&$held) {
            $other = JsaInferenceGuard::acquire();
            $held[] = $other === null;
            if ($other !== null) { JsaInferenceGuard::release($other); }
            $body = "{\"message\":{\"content\":\"Halo\"},\"done\":false}\n";
            if (count($held) === 1) { $body .= "{\"done\":true}\n"; }
            return Http::response($body, 200, ['Content-Type' => 'application/x-ndjson']);
        }]);
        $complete = $this->streamText($this->postJson(self::ROUTE, ['message' => 'Halo!']));
        $this->assertStringContainsString('"type":"delta"', $complete);
        $this->assertStringContainsString('"type":"done"', $complete);
        $this->assertLeaseAvailable();
        $partial = $this->streamText($this->postJson(self::ROUTE, ['message' => 'Halo!']));
        $this->assertStringContainsString('"type":"error"', $partial);
        $this->assertStringNotContainsString('"type":"done"', $partial);
        $this->assertSame([true, true], $held);
        $this->assertLeaseAvailable();
    }

    public function test_cashier_token_limit_is_not_reported_as_complete(): void
    {
        $this->asRole('kasir');
        Http::preventStrayRequests();
        $body = json_encode(['message' => ['content' => 'Jawaban sebagian'], 'done' => false])."\n"
            .json_encode(['done' => true, 'done_reason' => 'length'])."\n";
        Http::fake([self::URL => Http::response($body, 200, ['Content-Type' => 'application/x-ndjson'])]);
        $stream = $this->streamText($this->postJson(self::ROUTE, ['message' => 'Halo!']));
        $this->assertStringContainsString('"type":"delta"', $stream);
        $this->assertStringContainsString('"type":"error"', $stream);
        $this->assertStringContainsString('Jawaban mencapai batas panjang', $stream);
        $this->assertStringNotContainsString('"type":"done"', $stream);
        $this->assertLeaseAvailable();
    }

    public function test_deterministic_calculation_does_not_require_ai_lease(): void
    {
        $this->asRole('owner');
        Http::preventStrayRequests();
        Http::fake();
        $lock = JsaInferenceGuard::acquire();
        $this->assertNotNull($lock);
        try {
            $this->postJson(self::ROUTE, ['message' => 'Jika dari 100 porsi menjadi 75 porsi, berapa persen?'])
                ->assertOk()->assertJsonPath('calculation_verified', true);
            Http::assertNothingSent();
        } finally {
            JsaInferenceGuard::release($lock);
        }
    }

    public function test_unsupported_lock_store_fails_closed(): void
    {
        config(['cache.default' => 'failover']);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Unsupported JSA inference lock store.');
        JsaInferenceGuard::acquire();
    }
}
