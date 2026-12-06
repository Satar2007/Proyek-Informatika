<?php
namespace Tests\Feature;
use App\Models\Category;
use App\Models\Menu;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;
final class CheckoutIdempotencyTest extends TestCase
{
    use DatabaseTransactions;
    protected function setUp(): void
    {
        parent::setUp();
        $db = DB::connection();
        $githubCi = getenv('GITHUB_ACTIONS') === 'true' && getenv('CI') === 'true';
        $expectedUser = $githubCi ? 'ci_test' : 'jimny_test';
        if (!app()->environment('testing')
            || $db->getDriverName() !== 'mysql'
            || $db->getDatabaseName() !== 'satar_integrated_test'
            || $db->getConfig('host') !== '127.0.0.1'
            || (string) $db->getConfig('port') !== '3306'
            || $db->getConfig('username') !== $expectedUser
            || (bool) config('midtrans.is_production')) {
            throw new \RuntimeException('Unsafe testing configuration.');
        }
        $identity = $db->selectOne('SELECT CURRENT_USER() AS account, DATABASE() AS db_name');
        // The official MySQL CI service creates ci_test@%; local remains exact.
        $accounts = $githubCi ? ['ci_test@%'] : ['jimny_test@localhost'];
        if ($identity->db_name !== 'satar_integrated_test'
            || !in_array($identity->account, $accounts, true)) {
            throw new \RuntimeException('Unsafe testing database identity.');
        }
        if (config('midtrans.server_key')) {
            throw new \RuntimeException('Unsafe payment configuration.');
        }
        Http::preventStrayRequests();
    }
    private function fixture(int $stock): array
    {
        $admin=User::factory()->create(['role'=>'admin']);
        $category=Category::create(['nama_kategori'=>'Rafael probe '.Str::random(8)]);
        $menu=Menu::create(['category_id'=>$category->id,'nama_menu'=>'Rafael probe','slug'=>'rafael-probe-'.Str::random(12),'harga'=>10000,'stok'=>$stock,'minimum_stok'=>0,'is_active'=>true]);
        $payload=['nama_pelanggan'=>'Synthetic test','cart'=>[['menu_id'=>$menu->id,'qty'=>1]],'metode'=>'cash','uang_diterima'=>20000,'diskon'=>0];
        $this->actingAs($admin);
        return [$menu,$payload];
    }
    private function counts(): array
    {
        return array_map(fn($t)=>DB::table($t)->count(),['transactions','transaction_details','payments','stock_logs','checkout_idempotencies']);
    }
    public function test_insufficient_cash_is_atomic(): void
    {
        [$menu,$payload]=$this->fixture(5);$before=$this->counts();
        $payload['uang_diterima']=1;
        $this->postJson('/kasir/checkout',$payload)->assertStatus(422);
        $this->assertSame($before,$this->counts());
        $this->assertSame(5,(int)$menu->fresh()->stok);
    }
    public function test_sequential_checkout_cannot_oversell_last_item(): void
    {
        [$menu,$payload]=$this->fixture(1);
        $this->postJson('/kasir/checkout',$payload)->assertOk()->assertJsonPath('success',true);
        $before=$this->counts();
        $this->postJson('/kasir/checkout',$payload)->assertStatus(422);
        $this->assertSame($before,$this->counts());
        $this->assertSame(0,(int)$menu->fresh()->stok);
    }
    public function test_same_idempotency_key_does_not_create_duplicate_cash_sale(): void
    {
        [$menu,$payload]=$this->fixture(5);$key=(string)Str::uuid();
        $headers=['Idempotency-Key'=>$key];
        $first=$this->postJson('/kasir/checkout',$payload,$headers)->assertOk()->assertJsonPath('success',true)->json();
        $before=$this->counts();
        $this->postJson('/kasir/checkout',$payload,$headers)->assertOk()->assertExactJson($first);
        $this->assertSame($before,$this->counts());
        $this->assertSame(4,(int)$menu->fresh()->stok);
    }
    public function test_same_key_different_payload_is_rejected(): void
    {
        [$menu,$payload]=$this->fixture(5);$headers=['Idempotency-Key'=>(string)Str::uuid()];
        $this->postJson('/kasir/checkout',$payload,$headers)->assertOk();
        $before=$this->counts();$payload['cart'][0]['qty']=2;
        $this->postJson('/kasir/checkout',$payload,$headers)->assertStatus(409)->assertJsonPath('code','IDEMPOTENCY_CONFLICT');
        $this->assertSame($before,$this->counts());$this->assertSame(4,(int)$menu->fresh()->stok);
    }
    public function test_different_keys_can_create_distinct_sales(): void
    {
        [$menu,$payload]=$this->fixture(5);
        $one=$this->postJson('/kasir/checkout',$payload,['Idempotency-Key'=>(string)Str::uuid()])->assertOk()->json('transaksi_id');
        $two=$this->postJson('/kasir/checkout',$payload,['Idempotency-Key'=>(string)Str::uuid()])->assertOk()->json('transaksi_id');
        $this->assertNotSame($one,$two);$this->assertSame(3,(int)$menu->fresh()->stok);
    }
    public function test_key_is_scoped_to_authenticated_actor(): void
    {
        [$menu,$payload]=$this->fixture(5);$headers=['Idempotency-Key'=>(string)Str::uuid()];
        $one=$this->postJson('/kasir/checkout',$payload,$headers)->assertOk()->json('transaksi_id');
        $this->actingAs(User::factory()->create(['role'=>'admin']));
        $two=$this->postJson('/kasir/checkout',$payload,$headers)->assertOk()->json('transaksi_id');
        $this->assertNotSame($one,$two);$this->assertSame(3,(int)$menu->fresh()->stok);
    }
    public function test_failed_keyed_checkout_rolls_back_and_can_retry(): void
    {
        [$menu,$payload]=$this->fixture(5);$headers=['Idempotency-Key'=>(string)Str::uuid()];$before=$this->counts();
        $bad=$payload;$bad['uang_diterima']=1;
        $this->postJson('/kasir/checkout',$bad,$headers)->assertStatus(422);
        $this->assertSame($before,$this->counts());
        $this->postJson('/kasir/checkout',$payload,$headers)->assertOk();
        $this->assertSame(4,(int)$menu->fresh()->stok);
    }
    public function test_qris_retry_does_not_reserve_stock_twice(): void
    {
        [$menu,$payload]=$this->fixture(5);$headers=['Idempotency-Key'=>(string)Str::uuid()];$payload['metode']='qris';unset($payload['uang_diterima']);
        $first=$this->postJson('/kasir/checkout',$payload,$headers)->assertOk()->json();$before=$this->counts();$stock=(int)$menu->fresh()->stok;
        $this->postJson('/kasir/checkout',$payload,$headers)->assertOk()->assertExactJson($first);
        $this->assertSame($before,$this->counts());$this->assertSame($stock,(int)$menu->fresh()->stok);
    }
    public function test_malformed_key_is_rejected_without_side_effects(): void
    {
        [$menu,$payload]=$this->fixture(5);$before=$this->counts();
        $this->postJson('/kasir/checkout',$payload,['Idempotency-Key'=>'short'])->assertStatus(422)->assertJsonPath('code','INVALID_IDEMPOTENCY_KEY');
        $this->assertSame($before,$this->counts());$this->assertSame(5,(int)$menu->fresh()->stok);
    }
    public function test_key_does_not_bypass_attendance(): void
    {
        [$menu,$payload]=$this->fixture(5);$before=$this->counts();
        $this->actingAs(User::factory()->create(['role'=>'kasir']));
        $this->postJson('/kasir/checkout',$payload,['Idempotency-Key'=>(string)Str::uuid()])->assertStatus(403)->assertJsonPath('code','ATTENDANCE_REQUIRED');
        $this->assertSame($before,$this->counts());$this->assertSame(5,(int)$menu->fresh()->stok);
    }
}
