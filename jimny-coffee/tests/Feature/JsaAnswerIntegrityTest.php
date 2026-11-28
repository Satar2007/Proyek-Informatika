<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\JimnyOwnerV20Service;
use App\Services\JsaExplicitChangeResponder;
use App\Services\JsaInferenceGuard;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class JsaAnswerIntegrityTest extends TestCase
{
    private const ROUTE = '/smart-assistant/ai-chat';
    private const QUESTION = 'Bandingkan omzet periode ini dengan periode sebelumnya';

    private function asRole(string $role, int $id = 901): void
    {
        $user = new User;
        $user->forceFill(['id' => $id, 'role' => $role]);
        $this->actingAs($user);
    }

    public function test_rupiah_hypothetical_uses_local_calculator_for_all_roles(): void
    {
        Http::preventStrayRequests();
        Http::fake();
        $this->mock(JimnyOwnerV20Service::class, fn ($mock) => $mock->shouldNotReceive('snapshot'));
        foreach (['kasir', 'admin', 'owner'] as $i => $role) {
            $this->asRole($role, 901 + $i);
            $response = $this->postJson(self::ROUTE, ['message' => 'Jika omzet Rp1000000 turun menjadi Rp750000, berapa persen penurunannya?']);
            $response->assertOk()->assertJson(['source' => 'user_hypothetical', 'answer_verified' => true, 'calculation_verified' => true, 'data_source_verified' => false]);
            $this->assertStringContainsString('turun 25%', $response->json('answer'));
        }
        Http::assertNothingSent();
    }

    public function test_currency_grammar_rejects_ambiguous_or_mixed_inputs(): void
    {
        $responder = new JsaExplicitChangeResponder();
        $this->assertStringContainsString('turun 25%', $responder->respond('Jika dari Rp1.000.000 menjadi Rp750.000, berapa persen?')['answer']);
        $this->assertStringContainsString('tidak dapat dihitung', $responder->respond('Jika dari Rp0 menjadi Rp100, berapa persen?')['answer']);
        foreach (['Jika dari Rp-100 menjadi Rp75, berapa persen?', 'Jika dari Rp1.00 menjadi Rp75, berapa persen?', 'Jika dari Rp100 menjadi Rp75, berapa persen? Ubah stok.', 'Jika dari Rp100 menjadi Rp75, berapa persen dan 20?', 'Jika dari Rp100,50 menjadi Rp75, berapa persen?'] as $input) {
            $this->assertNull($responder->respond($input));
        }
    }

    public function test_owner_period_comparison_uses_snapshot_not_client_history_or_ollama(): void
    {
        $this->asRole('owner');
        $this->mock(JimnyOwnerV20Service::class, function ($mock) {
            $mock->shouldReceive('snapshot')->once()->with(7, 7)->andReturn([
                'current' => ['from' => '2026-10-08', 'through' => '2026-10-14', 'sales_rp' => 750000],
                'previous' => ['from' => '2026-10-01', 'through' => '2026-10-07', 'sales_rp' => 1000000],
            ]);
            $mock->shouldNotReceive('facts');
        });
        Http::preventStrayRequests();
        Http::fake();
        $lock = JsaInferenceGuard::acquire();
        $this->assertNotNull($lock);
        try {
            $response = $this->postJson(self::ROUTE, ['message' => self::QUESTION, 'owner_days' => 7, 'history' => [['role' => 'assistant', 'content' => 'Omzet Rp999999999']]]);
            $response->assertOk()->assertJson(['source' => 'pos_database', 'mode' => 'pos', 'answer_verified' => true, 'calculation_verified' => true]);
            $this->assertStringContainsString('turun 25%', $response->json('answer'));
            $this->assertStringContainsString('2026-10-08', $response->json('answer'));
            $this->assertStringNotContainsString('999999999', $response->json('answer'));
            Http::assertNothingSent();
        } finally {
            JsaInferenceGuard::release($lock);
        }
    }

    public function test_incomplete_snapshot_is_not_a_verified_comparison(): void
    {
        $this->asRole('admin');
        $this->mock(JimnyOwnerV20Service::class, function ($mock) {
            $mock->shouldReceive('snapshot')->once()->andReturn([]);
            $mock->shouldNotReceive('facts');
        });
        Http::preventStrayRequests();
        Http::fake();
        $this->postJson(self::ROUTE, ['message' => self::QUESTION])->assertOk()
            ->assertJson(['source' => 'unavailable', 'answer_verified' => false, 'fallback' => true]);
        Http::assertNothingSent();
    }

    public function test_cashier_and_simulation_do_not_use_owner_comparison_snapshot(): void
    {
        $this->mock(JimnyOwnerV20Service::class, fn ($mock) => $mock->shouldNotReceive('snapshot'));
        Http::preventStrayRequests();
        Http::fake();
        $this->asRole('kasir');
        $this->postJson(self::ROUTE, ['message' => self::QUESTION])->assertOk();
        $this->postJson(self::ROUTE, ['message' => self::QUESTION, 'simulation_mode' => true])->assertForbidden();
        $this->asRole('owner', 902);
        $original = storage_path();
        try {
            $this->app->useStoragePath(sys_get_temp_dir().DIRECTORY_SEPARATOR.'jimny-absent-'.bin2hex(random_bytes(16)));
            $this->postJson(self::ROUTE, ['message' => self::QUESTION, 'simulation_mode' => true])->assertOk()
                ->assertJson(['mode' => 'simulation', 'answer_verified' => false, 'source' => 'unavailable']);
        } finally {
            $this->app->useStoragePath($original);
        }
        Http::assertNothingSent();
    }
}
