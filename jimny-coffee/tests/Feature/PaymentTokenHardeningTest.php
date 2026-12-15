<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\Transaction;
use App\Models\User;
use App\Services\MidtransService;
use App\Services\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class PaymentTokenHardeningTest extends TestCase
{
    private bool $freshSchemaReady = false;

    // The payment intent must commit outside any test-level transaction.
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertDedicatedTestDatabase();
        Http::preventStrayRequests();
        $this->freshSchema();
        $this->freshSchemaReady = true;
    }

    private function assertDedicatedTestDatabase(): void
    {
        $db = DB::connection();
        $githubCi = getenv('GITHUB_ACTIONS') === 'true' && getenv('CI') === 'true';
        $expectedUser = $githubCi ? 'ci_test' : 'jimny_test';
        $expectedAccount = $githubCi ? 'ci_test@%' : 'jimny_test@localhost';
        if (!app()->environment('testing')
            || $db->getDriverName() !== 'mysql'
            || $db->getDatabaseName() !== 'satar_integrated_test'
            || $db->getConfig('host') !== '127.0.0.1'
            || (string) $db->getConfig('port') !== '3306'
            || $db->getConfig('username') !== $expectedUser
            || !empty($db->getConfig('url'))
            || !empty($db->getConfig('unix_socket'))
            || $db->transactionLevel() !== 0
            || (bool) config('midtrans.is_production')
            || config('midtrans.server_key')) {
            throw new RuntimeException('Unsafe payment test database configuration.');
        }
        $identity = $db->selectOne('SELECT CURRENT_USER() AS account, DATABASE() AS db_name, @@port AS server_port');
        if ($identity->db_name !== 'satar_integrated_test'
            || $identity->account !== $expectedAccount
            || (int) $identity->server_port !== 3306) {
            throw new RuntimeException('Unsafe payment test database identity.');
        }
    }

    private function freshSchema(): void
    {
        // Never roll back the protective intent migration to clean up test data.
        // Invalidate the shared state before DDL, even on failure.
        $this->assertDedicatedTestDatabase();
        RefreshDatabaseState::$migrated = false;
        $this->artisan('migrate:fresh', ['--force' => true])->assertExitCode(0);
        $this->assertTrue(DB::getSchemaBuilder()->hasTable('user_role_audits'));
        $this->assertTrue(DB::getSchemaBuilder()->hasColumn('payments', 'midtrans_token_attempted_at'));
        $this->assertSame(0, DB::transactionLevel());
    }

    protected function tearDown(): void
    {
        try {
            // Remove committed fixture rows even if the following test uses
            // DatabaseTransactions instead of RefreshDatabase.
            if ($this->freshSchemaReady) {
                $this->freshSchema();
            }
        } finally {
            RefreshDatabaseState::$migrated = false;
            parent::tearDown();
        }
    }

    private function paymentFor(User $cashier, string $reservation = 'reserved'): Payment
    {
        $transaction = Transaction::create([
            'kode_transaksi' => 'TEST-PAYMENT-'.uniqid(),
            'user_id' => $cashier->id,
            'nama_pelanggan' => 'Payment Test',
            'total' => 10000,
            'pajak' => 0,
            'diskon' => 0,
            'grand_total' => 10000,
            'status' => 'pending',
            'payment_status' => 'unpaid',
            'payment_method' => 'qris',
            'stock_reservation_status' => $reservation,
        ]);

        return Payment::create([
            'transaction_id' => $transaction->id,
            'metode' => 'qris',
            'external_id' => 'PAY-TEST-'.uniqid(),
            'payment_status' => 'waiting',
        ]);
    }

    public function test_locked_state_conflict_returns_409_without_calling_midtrans(): void
    {
        $cashier = User::factory()->create([
            'role' => 'kasir',
        ]);

        $payment = $this->paymentFor($cashier, 'none');

        $fake = new class extends MidtransService {
            public int $calls = 0;

            public function __construct() {}

            public function buatSnapToken(Payment $payment): string
            {
                $this->calls++;
                return 'SHOULD-NOT-BE-CALLED';
            }
        };

        $this->app->instance(MidtransService::class, $fake);

        $response = $this
            ->actingAs($cashier)
            ->post(route('payment.token', $payment->id));

        $response
            ->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Transaksi tidak lagi menunggu pembayaran.');

        $this->assertSame(0, $fake->calls);
    }

    public function test_snap_token_network_call_runs_outside_database_transaction(): void
    {
        $cashier = User::factory()->create([
            'role' => 'kasir',
        ]);

        $payment = $this->paymentFor($cashier);
        $transactionLevelBeforeRequest = DB::transactionLevel();
        $this->assertSame(0, $transactionLevelBeforeRequest);

        $fake = new class extends MidtransService {
            public int $transactionLevelDuringRequest = -1;

            public function __construct() {}

            public function buatSnapToken(Payment $payment): string
            {
                $this->transactionLevelDuringRequest = DB::transactionLevel();
                return 'TEST-SNAP-TOKEN-OUTSIDE-TRANSACTION';
            }
        };

        $this->app->instance(MidtransService::class, $fake);

        $this->actingAs($cashier)
            ->post(route('payment.token', $payment->id))
            ->assertOk()
            ->assertJsonPath('snap_token', 'TEST-SNAP-TOKEN-OUTSIDE-TRANSACTION');

        $this->assertSame(
            $transactionLevelBeforeRequest,
            $fake->transactionLevelDuringRequest
        );
        $this->assertSame(0, $fake->transactionLevelDuringRequest);
        $this->assertNotNull($payment->fresh()->midtrans_token_attempted_at);
        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'midtrans_snap_token' => 'TEST-SNAP-TOKEN-OUTSIDE-TRANSACTION',
        ]);
    }

    public function test_midtrans_failure_still_returns_503(): void
    {
        $cashier = User::factory()->create([
            'role' => 'kasir',
        ]);

        $payment = $this->paymentFor($cashier);

        $fake = new class extends MidtransService {
            public function __construct() {}

            public function buatSnapToken(Payment $payment): string
            {
                throw new RuntimeException('Simulasi kegagalan Midtrans.');
            }
        };

        $this->app->instance(MidtransService::class, $fake);

        $response = $this
            ->actingAs($cashier)
            ->post(route('payment.token', $payment->id));

        $response
            ->assertStatus(503)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Pembayaran Midtrans belum dapat dibuka.');
    }

    public function test_status_synchronization_requires_post_and_keeps_get_read_only(): void
    {
        $cashier = User::factory()->create([
            'role' => 'kasir',
        ]);

        $payment = $this->paymentFor($cashier);
        $payment->update([
            'midtrans_snap_token' => 'TEST-SNAP-TOKEN',
        ]);

        $fake = new class extends MidtransService {
            public int $calls = 0;

            public function __construct() {}

            public function ambilStatus(Payment $payment): ?object
            {
                $this->calls++;
                return null;
            }
        };

        $this->app->instance(MidtransService::class, $fake);

        $this->actingAs($cashier)
            ->get(route('payment.check', $payment->id))
            ->assertStatus(405);

        $this->assertSame(0, $fake->calls);

        $this->actingAs($cashier)
            ->post(route('payment.check', $payment->id))
            ->assertOk()
            ->assertJsonPath('status', 'waiting');

        $this->assertSame(1, $fake->calls);
    }

    public function test_legacy_manual_confirmation_cannot_mark_payment_paid(): void
    {
        $cashier = User::factory()->create([
            'role' => 'kasir',
        ]);

        $payment = $this->paymentFor($cashier);

        try {
            app(PaymentService::class)->konfirmasiPayment($payment);
            $this->fail('Manual confirmation must be disabled.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString(
                'Konfirmasi pembayaran manual dinonaktifkan',
                $exception->getMessage()
            );
        }

        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'payment_status' => 'waiting',
        ]);

        $this->assertDatabaseHas('transactions', [
            'id' => $payment->transaction_id,
            'status' => 'pending',
            'payment_status' => 'unpaid',
        ]);
    }

    public function test_cashier_cannot_request_token_for_another_cashier_payment(): void
    {
        $ownerCashier = User::factory()->create([
            'role' => 'kasir',
        ]);

        $otherCashier = User::factory()->create([
            'role' => 'kasir',
        ]);

        $payment = $this->paymentFor($ownerCashier);

        $fake = new class extends MidtransService {
            public int $calls = 0;

            public function __construct() {}

            public function buatSnapToken(Payment $payment): string
            {
                $this->calls++;
                return 'SHOULD-NOT-BE-CALLED';
            }
        };

        $this->app->instance(MidtransService::class, $fake);

        $response = $this
            ->actingAs($otherCashier)
            ->post(route('payment.token', $payment->id));

        $response->assertNotFound();
        $this->assertSame(0, $fake->calls);
    }
}
