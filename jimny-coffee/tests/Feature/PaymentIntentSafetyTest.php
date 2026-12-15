<?php
namespace Tests\Feature;

use App\Http\Controllers\PaymentController;
use App\Models\Payment;
use App\Models\User;
use App\Services\MidtransService;
use App\Services\PaymentStatusService;
use App\Services\StockReservationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

final class PaymentIntentSafetyTest extends TestCase
{
    private const MARKER = 'SYNTHETIC_C2_TRANSPORT_OR_WRITE_FAULT';
    private Payment $payment;
    private User $actor;
    private bool $sqliteFixtureReady = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertTrue(app()->environment('testing'));
        $this->assertFalse((bool) config('midtrans.is_production'));
        $this->assertEmpty(config('midtrans.server_key'));
        // The normal CI suite uses MySQL. Only this test class uses a fresh
        // in-memory SQLite database; no MySQL schema or data is touched here.
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite' => [
                'driver' => 'sqlite',
                'url' => null,
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => true,
                'transaction_mode' => 'DEFERRED',
            ],
        ]);
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');
        $this->sqliteFixtureReady = true;
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertEmpty(config('database.connections.sqlite.url'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('sync', config('queue.default'));
        $this->assertFalse((bool) config('midtrans.is_production'));
        config(['midtrans.lock_store'=>'array', 'midtrans.lock_seconds'=>180]);
        Http::preventStrayRequests();
        // A mock is installed in every test before invoking a payment path.
        // No SDK calls or real credentials are needed.
        $this->mock(MidtransService::class);
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::create('transactions', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('user_id');
            $t->integer('grand_total'); $t->string('status');
            $t->string('payment_status'); $t->string('payment_method');
            $t->string('stock_reservation_status'); $t->timestamp('paid_at')->nullable();
            $t->timestamps();
        });
        Schema::create('payments', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('transaction_id')->unique();
            $t->string('metode'); $t->string('external_id')->unique();
            $t->string('payment_status'); $t->string('midtrans_snap_token')->nullable();
            $t->timestamp('paid_at')->nullable(); $t->timestamp('expired_at')->nullable();
            $t->timestamps();
        });
        (require database_path('migrations/2026_12_14_180000_add_midtrans_token_attempted_at_to_payments.php'))->up();
        DB::table('transactions')->insert(['id'=>1,'user_id'=>8801,'grand_total'=>10300,
            'status'=>'pending','payment_status'=>'unpaid','payment_method'=>'qris',
            'stock_reservation_status'=>'reserved']);
        DB::table('payments')->insert(['id'=>1,'transaction_id'=>1,'metode'=>'qris',
            'external_id'=>'C1-SYNTHETIC-ORDER','payment_status'=>'waiting',
            'expired_at'=>now()->addMinutes(5)]);
        $this->payment=Payment::findOrFail(1);
        $this->actor=new User;
        $this->actor->forceFill(['id'=>8801,'role'=>'kasir']);
        $this->actingAs($this->actor);
    }
    protected function tearDown(): void
    {
        try {
            if ($this->sqliteFixtureReady) {
                DB::purge('sqlite');
            }
        } finally {
            parent::tearDown();
        }
    }

    private function gateway(): \Mockery\MockInterface
    {
        return app(MidtransService::class);
    }
    private function controller(): PaymentController
    {
        return app(PaymentController::class);
    }
    private function remote(array $changes=[]): object
    {
        return (object) array_replace(['order_id'=>'C1-SYNTHETIC-ORDER',
            'gross_amount'=>'10300.00','currency'=>'IDR','status_code'=>'200',
            'transaction_status'=>'settlement','fraud_status'=>'accept'], $changes);
    }
    private function token(bool $expired=false): void
    {
        $this->payment->update(['midtrans_snap_token'=>'C1-SYNTHETIC-TOKEN',
            'expired_at'=>$expired ? now()->subMinute() : now()->addMinutes(5)]);
    }
    private function pending(): void
    {
        $this->assertDatabaseHas('payments',['id'=>1,'payment_status'=>'waiting','paid_at'=>null]);
        $this->assertDatabaseHas('transactions',['id'=>1,'status'=>'pending','payment_status'=>'unpaid',
            'stock_reservation_status'=>'reserved','paid_at'=>null]);
        $this->assertDatabaseCount('payments',1);
        $this->assertDatabaseCount('transactions',1);
        $this->assertSame(0, DB::transactionLevel());
    }
    private function lockReleased(): void
    {
        $lock=Cache::store('array')->lock('midtrans:snap-token:1',180);
        $this->assertTrue($lock->get());
        $lock->release();
    }
    private function noStockMutation(): void
    {
        $this->mock(StockReservationService::class,function($m){
            $m->shouldNotReceive('complete'); $m->shouldNotReceive('release');
        });
    }
    private function failTokenPersistence(): void
    {
        DB::unprepared("CREATE TRIGGER c1_reject_token BEFORE UPDATE ON payments WHEN NEW.midtrans_snap_token IS NOT NULL BEGIN SELECT RAISE(ABORT, 'C1 synthetic write failure'); END");
    }
    private function assertLostToken(): void
    {
        $r=$this->controller()->token(1);
        $this->assertSame(503,$r->getStatusCode());
        $this->assertArrayNotHasKey('snap_token',$r->getData(true));
        $this->pending();
        $this->assertNull(Payment::findOrFail(1)->midtrans_snap_token);
        $this->lockReleased();
    }
    private function expireLocal(): void
    {
        Payment::findOrFail(1)->update(['expired_at'=>now()->subMinute()]);
    }
    public function test_C201_never_attempted_expiry_is_unchanged(): void
    {
        $this->expireLocal();
        $this->gateway()->shouldNotReceive('ambilStatus');
        $this->gateway()->shouldNotReceive('buatSnapToken');
        $this->mock(StockReservationService::class,function($m){
            $m->shouldReceive('release')->once()->with(1);
            $m->shouldNotReceive('complete');
        });
        $this->assertSame('expired',app(PaymentStatusService::class)->expireExpiredQris(1));
    }
    public function test_C202_token_normal_and_reuse_intent_committed_before_remote(): void
    {
        $this->noStockMutation();
        $this->gateway()->shouldReceive('buatSnapToken')->once()->andReturnUsing(function($p){
            $this->assertSame(0, DB::transactionLevel());
            $this->assertNotNull(Payment::findOrFail(1)->midtrans_token_attempted_at);
            $this->assertNull(Payment::findOrFail(1)->midtrans_snap_token);
            return 'C2-TOKEN';
        });
        foreach ([1,2] as $i) {
            $r=$this->controller()->token(1);
            $this->assertSame(200,$r->getStatusCode());
            $this->assertSame('C2-TOKEN',$r->getData(true)['snap_token']);
        }
        $this->assertSame('C2-TOKEN',Payment::findOrFail(1)->midtrans_snap_token);
        $this->lockReleased();
    }
    public function test_C203_local_intent_write_failure_never_calls_gateway(): void
    {
        $this->noStockMutation();
        $this->gateway()->shouldNotReceive('buatSnapToken');
        DB::unprepared("CREATE TRIGGER c2_reject_intent BEFORE UPDATE ON payments WHEN NEW.midtrans_token_attempted_at IS NOT NULL BEGIN SELECT RAISE(ABORT, 'synthetic intent write failure'); END");
        $this->assertLostToken();
        $this->assertNull(Payment::findOrFail(1)->midtrans_token_attempted_at);
    }
    public function test_C204_remote_success_local_failure_blocks_retry_and_expiry(): void
    {
        $this->noStockMutation(); $this->failTokenPersistence();
        $g=$this->gateway();
        $g->shouldReceive('buatSnapToken')->once()->andReturn('C2-REMOTE-TOKEN');
        $g->shouldReceive('ambilStatus')->twice()->andReturn(null);
        $g->shouldNotReceive('batalkanSesiSnap');
        $this->assertLostToken();
        $this->assertNotNull(Payment::findOrFail(1)->midtrans_token_attempted_at);
        DB::unprepared('DROP TRIGGER c1_reject_token');
        $this->assertSame(409,$this->controller()->token(1)->getStatusCode());
        $r=$this->controller()->check(1);
        $this->assertSame(200,$r->getStatusCode());
        $this->assertTrue($r->getData(true)['reconciliation_required']);
        $this->expireLocal();
        $this->assertSame('waiting',app(PaymentStatusService::class)->expireExpiredQris(1));
        $this->pending(); $this->lockReleased();
    }
    public function test_C205_transport_exception_leaves_intent_and_no_second_call(): void
    {
        $this->noStockMutation();
        $this->gateway()->shouldReceive('buatSnapToken')->once()->andThrow(new RuntimeException(self::MARKER));
        $this->assertLostToken();
        $this->assertNotNull(Payment::findOrFail(1)->midtrans_token_attempted_at);
        $this->assertSame(409,$this->controller()->token(1)->getStatusCode());
        $this->pending();
    }
    public function test_C206_late_settlement_reconciles_and_consumes_reservation_once(): void
    {
        Payment::findOrFail(1)->update(['midtrans_token_attempted_at'=>now()]);
        $this->gateway()->shouldReceive('ambilStatus')->once()->andReturn($this->remote());
        $r=$this->controller()->check(1);
        $this->assertSame(200,$r->getStatusCode());
        $this->assertSame('paid',$r->getData(true)['status']);
        $this->assertSame('paid',app(PaymentStatusService::class)->applyRemoteStatus(1,$this->remote()));
        $this->assertDatabaseHas('transactions',['id'=>1,'status'=>'success','payment_status'=>'paid','stock_reservation_status'=>'consumed']);
        $this->assertDatabaseHas('payments',['id'=>1,'payment_status'=>'paid']);
    }
    public function test_C207_manual_cancel_preserves_ambiguous_reservation(): void
    {
        Payment::findOrFail(1)->update(['midtrans_token_attempted_at'=>now()]);
        $this->noStockMutation();
        $this->gateway()->shouldNotReceive('ambilStatus');
        $this->gateway()->shouldNotReceive('batalkanSesiSnap');
        $this->gateway()->shouldNotReceive('batalkanTransaksiMidtrans');
        $r=$this->post(route('transaksi.cancel',1));
        $r->assertRedirect()->assertSessionHas('error');
        $this->pending(); $this->lockReleased();
    }
    public function test_C208_existing_pending_blank_token_is_quarantined_by_migration(): void
    {
        $migration=require database_path('migrations/2026_12_14_180000_add_midtrans_token_attempted_at_to_payments.php');
        $migration->down();
        DB::table('payments')->insert(['id'=>2,'transaction_id'=>2,'metode'=>'qris','external_id'=>'LEGACY-TOKEN','payment_status'=>'waiting','midtrans_snap_token'=>'SAVED']);
        DB::table('payments')->insert(['id'=>3,'transaction_id'=>3,'metode'=>'qris','external_id'=>'LEGACY-PAID','payment_status'=>'paid']);
        $migration->up();
        $this->assertTrue(Payment::findOrFail(1)->hasUnresolvedSnapAttempt());
        $this->assertNull(Payment::findOrFail(2)->midtrans_token_attempted_at);
        $this->assertNull(Payment::findOrFail(3)->midtrans_token_attempted_at);
        $this->expectException(RuntimeException::class);
        $migration->down();
    }
    public function test_C209_outer_transaction_does_not_call_gateway(): void
    {
        $this->noStockMutation(); $this->gateway()->shouldNotReceive('buatSnapToken');
        DB::beginTransaction();
        try {
            $r=$this->controller()->token(1);
            $this->assertSame(503,$r->getStatusCode());
            $this->assertNull(Payment::findOrFail(1)->midtrans_token_attempted_at);
        } finally { DB::rollBack(); }
        $this->pending(); $this->lockReleased();
    }
    public function test_C210_expiry_reconciles_confirmed_remote_settlement(): void
    {
        Payment::findOrFail(1)->update(['midtrans_token_attempted_at'=>now()]);
        $this->expireLocal();
        $this->gateway()->shouldReceive('ambilStatus')->once()->andReturn($this->remote());
        $this->assertSame('paid',app(PaymentStatusService::class)->expireExpiredQris(1));
        $this->assertDatabaseHas('transactions',['id'=>1,'status'=>'success','stock_reservation_status'=>'consumed']);
        $this->lockReleased();
    }
}
