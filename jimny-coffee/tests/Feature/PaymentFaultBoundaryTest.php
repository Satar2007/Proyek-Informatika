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

final class PaymentFaultBoundaryTest extends TestCase
{
    private const MARKER = 'SYNTHETIC_B6_TRANSPORT_OR_WRITE_FAULT';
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
            'external_id'=>'B6-SYNTHETIC-ORDER','payment_status'=>'waiting',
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
        return (object) array_replace(['order_id'=>'B6-SYNTHETIC-ORDER',
            'gross_amount'=>'10300.00','currency'=>'IDR','status_code'=>'200',
            'transaction_status'=>'settlement','fraud_status'=>'accept'], $changes);
    }
    private function token(bool $expired=false): void
    {
        $this->payment->update(['midtrans_snap_token'=>'B6-SYNTHETIC-TOKEN',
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
    public function test_B601_status_transport_failure_preserves_pending_and_redacts_error(): void
    {
        $this->token(); $this->noStockMutation();
        $this->gateway()->shouldReceive('ambilStatus')->once()->andThrow(new RuntimeException(self::MARKER));
        $r=$this->controller()->check(1);
        $this->assertSame(503,$r->getStatusCode());
        $this->assertSame('unknown',$r->getData(true)['status']);
        $this->assertStringNotContainsString(self::MARKER,$r->getContent());
        $this->pending();
    }
    public function test_B602_invalid_remote_amount_preserves_pending(): void
    {
        $this->token(); $this->noStockMutation();
        $this->gateway()->shouldReceive('ambilStatus')->once()->andReturn($this->remote(['gross_amount'=>'10300.01']));
        $r=$this->controller()->check(1);
        $this->assertSame(503,$r->getStatusCode());
        $this->assertSame('unknown',$r->getData(true)['status']);
        $this->pending();
    }
    public function test_B603_cancel_failure_and_disappearing_remote_remain_pending(): void
    {
        $this->token(true); $this->noStockMutation();
        $this->gateway()->shouldReceive('ambilStatus')->twice()->andReturn($this->remote(['transaction_status'=>'pending','status_code'=>'201']),null);
        $this->gateway()->shouldReceive('batalkanTransaksiMidtrans')->once()->andThrow(new RuntimeException(self::MARKER));
        $this->assertSame('waiting',app(PaymentStatusService::class)->expireExpiredQris(1));
        $this->pending(); $this->lockReleased();
    }
    public function test_B604_snap_cancel_recheck_transport_failure_preserves_reservation(): void
    {
        $this->token(true); $this->noStockMutation();
        $this->gateway()->shouldReceive('ambilStatus')->once()->ordered()->andReturn(null);
        $this->gateway()->shouldReceive('batalkanSesiSnap')->once()->ordered()->with(\Mockery::type(Payment::class),true)->andReturn(true);
        $this->gateway()->shouldReceive('ambilStatus')->once()->ordered()->andThrow(new RuntimeException(self::MARKER));
        try { app(PaymentStatusService::class)->expireExpiredQris(1); $this->fail('Expected transport exception'); }
        catch (RuntimeException $e) { $this->assertSame(self::MARKER,$e->getMessage()); }
        $this->pending(); $this->lockReleased();
    }
    public function test_B605_settlement_races_snap_cancellation_and_is_not_released(): void
    {
        $this->token(true);
        // Actual StockReservationService changes reserved -> consumed.
        // There are no release tables in this fixture; unexpected release fails.
        $this->gateway()->shouldReceive('ambilStatus')->once()->ordered()->andReturn(null);
        $this->gateway()->shouldReceive('batalkanSesiSnap')->once()->ordered()->with(\Mockery::type(Payment::class),true)->andReturn(true);
        $this->gateway()->shouldReceive('ambilStatus')->once()->ordered()->andReturn($this->remote());
        $service=app(PaymentStatusService::class);
        $this->assertSame('paid',$service->expireExpiredQris(1));
        $this->assertSame('paid',$service->applyRemoteStatus(1,$this->remote()));
        $this->assertDatabaseHas('payments',['id'=>1,'payment_status'=>'paid']);
        $this->assertDatabaseHas('transactions',['id'=>1,'status'=>'success','payment_status'=>'paid','stock_reservation_status'=>'consumed']);
        $this->assertNotNull(Payment::findOrFail(1)->paid_at);
        $this->lockReleased();
    }
    public function test_B606_settlement_write_failure_rolls_back_stock_and_can_reconcile(): void
    {
        $this->token();
        DB::unprepared("CREATE TRIGGER b6_reject_paid BEFORE UPDATE ON payments WHEN NEW.payment_status = 'paid' BEGIN SELECT RAISE(ABORT, 'B6 synthetic write failure'); END");
        $this->gateway()->shouldReceive('ambilStatus')->twice()->andReturn($this->remote());
        $r=$this->controller()->check(1);
        $this->assertSame(503,$r->getStatusCode());
        $this->assertSame('unknown',$r->getData(true)['status']);
        $this->pending(); // real StockReservationService::complete must roll back
        DB::unprepared('DROP TRIGGER b6_reject_paid');
        $r=$this->controller()->check(1);
        $this->assertSame(200,$r->getStatusCode());
        $this->assertSame('paid',$r->getData(true)['status']);
        $this->assertDatabaseHas('transactions',['id'=>1,'stock_reservation_status'=>'consumed','payment_status'=>'paid']);
        $this->assertDatabaseHas('payments',['id'=>1,'payment_status'=>'paid']);
    }
    public function test_B607_remote_token_success_local_write_failure_is_ambiguous(): void
    {
        $this->noStockMutation();
        DB::unprepared("CREATE TRIGGER b6_reject_token BEFORE UPDATE ON payments WHEN NEW.midtrans_snap_token IS NOT NULL BEGIN SELECT RAISE(ABORT, 'B6 synthetic write failure'); END");
        $this->gateway()->shouldReceive('buatSnapToken')->once()->andReturn('B6-SYNTHETIC-REMOTE-TOKEN');
        $r=$this->controller()->token(1);
        $this->assertSame(503,$r->getStatusCode());
        $this->assertSame(false,$r->getData(true)['success']);
        $this->assertArrayNotHasKey('snap_token',$r->getData(true));
        $this->pending();
        $this->assertNull(Payment::findOrFail(1)->midtrans_snap_token);
        $this->lockReleased();
        // PASS here confirms only local rollback and absence of automatic retry.
        // Remote token may still exist: do NOT infer safe expiry or retry.
    }
}
