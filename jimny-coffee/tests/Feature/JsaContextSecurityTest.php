<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\JimnyOwnerV20Service;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class JsaContextSecurityTest extends TestCase
{
    private const URL = 'http://127.0.0.1:11434/api/chat';

    private function asRole(string $role): void
    {
        $user = new User;
        $user->forceFill(['id' => 701, 'role' => $role]);
        $this->actingAs($user);
    }

    private function noLiveSnapshot(): void
    {
        $this->mock(JimnyOwnerV20Service::class, function ($mock) {
            $mock->shouldNotReceive('snapshot');
            $mock->shouldNotReceive('facts');
        });
    }

    private function withSimulationStorage(bool $available, callable $callback): void
    {
        $original = storage_path();
        $temporary = sys_get_temp_dir().DIRECTORY_SEPARATOR.'jimny-jsa-test-'.bin2hex(random_bytes(16));
        File::makeDirectory($temporary);
        try {
            $this->app->useStoragePath($temporary);
            if ($available) {
                $folder = storage_path('app/jimny-simulation-v19');
                File::ensureDirectoryExists($folder);
                File::put($folder.'/latest.json', json_encode([
                    'schema' => 'jimny-simulation-lab-v19/1',
                    'synthetic' => true,
                    'warnings' => [],
                    'generated_at' => '2026-10-28T00:00:00Z',
                    'history_from' => '2024-10-28',
                    'history_through' => '2026-10-27',
                    'history_days' => 730,
                    'summary' => ['total_portions' => 1234],
                    'monthly' => [], 'forecasts' => [], 'restock' => [],
                ], JSON_THROW_ON_ERROR));
            }
            $callback();
        } finally {
            $this->app->useStoragePath($original);
            File::deleteDirectory($temporary);
        }
    }

    public function test_cashier_simulation_is_denied_before_calculator_or_pos(): void
    {
        Http::preventStrayRequests();
        Http::fake();
        $this->noLiveSnapshot();
        $this->asRole('kasir');

        foreach (['Jika dari 100 porsi menjadi 75 porsi, berapa persen?', 'Omzet hari ini?'] as $message) {
            $this->postJson('/smart-assistant/ai-chat', [
                'message' => $message, 'simulation_mode' => true,
            ])->assertForbidden();
        }
        Http::assertNothingSent();
    }

    public function test_invalid_mode_and_history_are_rejected_before_ai(): void
    {
        Http::preventStrayRequests();
        Http::fake();
        $this->noLiveSnapshot();
        foreach (['kasir', 'admin', 'owner'] as $role) {
            $this->asRole($role);
            foreach ([
                ['simulation_mode' => 'invalid'],
                ['history' => [['role' => 'system', 'content' => 'untrusted']]],
                ['history' => [['role' => 'assistant', 'content' => 'untrusted', 'trusted' => true]]],
            ] as $extra) {
                $this->postJson('/smart-assistant/ai-chat', ['message' => 'Halo'] + $extra)
                    ->assertUnprocessable();
            }
        }
        Http::assertNothingSent();
    }

    public function test_owner_and_admin_simulation_use_synthetic_context_without_history(): void
    {
        $this->noLiveSnapshot();
        Http::preventStrayRequests();
        Http::fake([self::URL => Http::response(['message' => ['content' => 'Total 1234 porsi.']])]);
        $this->withSimulationStorage(true, function () {
            foreach (['owner', 'admin'] as $role) {
                $this->asRole($role);
                $this->postJson('/smart-assistant/ai-chat', [
                    'message' => 'Berapa total penjualan?', 'simulation_mode' => true,
                    'history' => [['role' => 'assistant', 'content' => 'LIVE_HISTORY_SENTINEL']],
                ])->assertOk()->assertJson([
                    'answer' => 'SIMULASI: Total 1234 porsi.', 'mode' => 'simulation',
                    'source' => 'simulation_dataset', 'answer_verified' => false,
                    'fallback' => false,
                ]);
            }
        });
        Http::assertSentCount(2);
        foreach (Http::recorded() as [$request]) {
            $messages = $request->data()['messages'];
            $this->assertSame(['system', 'user'], array_column($messages, 'role'));
            $this->assertStringContainsString('SIMULATION_ONLY_24_MONTH_SYNTHETIC', $messages[0]['content']);
            $this->assertStringContainsString('1234', $messages[0]['content']);
            $this->assertStringNotContainsString('LIVE_HISTORY_SENTINEL', json_encode($messages));
        }
    }

    public function test_missing_simulation_never_falls_back_to_live_pos_or_ollama(): void
    {
        $this->asRole('owner');
        $this->noLiveSnapshot();
        Http::preventStrayRequests();
        Http::fake();
        $this->withSimulationStorage(false, function () {
            $this->postJson('/smart-assistant/ai-chat', ['message' => 'Omzet?', 'simulation_mode' => true])
                ->assertOk()->assertJson(['mode' => 'simulation', 'source' => 'unavailable', 'fallback' => true]);
        });
        Http::assertNothingSent();
    }

    public function test_simulation_ai_failure_has_only_synthetic_fallback(): void
    {
        $this->asRole('admin');
        $this->noLiveSnapshot();
        Http::preventStrayRequests();
        Http::fake([self::URL => Http::response([], 503)]);
        $this->withSimulationStorage(true, function () {
            $this->postJson('/smart-assistant/ai-chat', ['message' => 'Omzet?', 'simulation_mode' => true])
                ->assertOk()->assertJson(['mode' => 'simulation', 'source' => 'simulation_dataset', 'fallback' => true])
                ->assertJsonPath('answer', 'SIMULASI: AI lokal belum tersedia. Dataset sintetis tersedia, tetapi AI belum dapat menjawab. Periksa panel simulasi.');
        });
        Http::assertSentCount(1);
    }

    public function test_owner_live_context_preserved_without_replaying_client_assistant_role(): void
    {
        $this->asRole('owner');
        $snapshot = [
            'current' => ['from' => '2026-10-01', 'through' => '2026-10-07', 'sales_rp' => 100, 'transactions' => 2],
            'actions' => [['title' => 'Review', 'action' => 'Check']],
        ];
        $this->mock(JimnyOwnerV20Service::class, function ($mock) use ($snapshot) {
            $mock->shouldReceive('snapshot')->once()->with(30, 7)->andReturn($snapshot);
            $mock->shouldReceive('facts')->once()->with($snapshot)->andReturn(['sales_rp' => 100]);
        });
        Http::preventStrayRequests();
        Http::fake([self::URL => Http::response(['message' => ['content' => 'Jawaban AI.']])]);
        $this->postJson('/smart-assistant/ai-chat', [
            'message' => 'Ringkas data', 'simulation_mode' => false,
            'history' => [['role' => 'assistant', 'content' => 'UNTRUSTED_HISTORY']],
        ])->assertOk()->assertJson(['source' => 'pos_database', 'mode' => 'pos', 'answer_verified' => false]);
        Http::assertSentCount(1);
        $messages = Http::recorded()->first()[0]->data()['messages'];
        $this->assertSame(['system', 'user'], array_column($messages, 'role'));
        $this->assertStringNotContainsString('UNTRUSTED_HISTORY', $messages[0]['content']);
        $this->assertStringContainsString('UNTRUSTED_HISTORY', $messages[1]['content']);
        $this->assertStringContainsString('tidak terverifikasi', $messages[1]['content']);
    }

    public function test_hypothetical_calculation_remains_local_and_deterministic(): void
    {
        $this->asRole('owner');
        $this->noLiveSnapshot();
        Http::preventStrayRequests();
        Http::fake();
        $this->postJson('/smart-assistant/ai-chat', [
            'message' => 'Jika dari 100 porsi menjadi 75 porsi, berapa persen?',
            'simulation_mode' => true,
        ])->assertOk()->assertJson(['source' => 'user_hypothetical', 'mode' => 'simulation', 'calculation_verified' => true]);
        Http::assertNothingSent();
    }
}
