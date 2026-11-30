<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Category;
use App\Models\Menu;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CashierAttendanceCheckoutTest extends TestCase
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
        $this->travelTo(now()->setTime(12, 0));
    }

    private function menu(): Menu
    {
        $category = Category::create(['nama_kategori' => 'Attendance test '.Str::random(8)]);
        return Menu::create([
            'category_id' => $category->id,
            'nama_menu' => 'Attendance test',
            'slug' => 'attendance-test-'.Str::random(12),
            'harga' => 10000,
            'stok' => 20,
            'minimum_stok' => 5,
            'is_active' => true,
        ]);
    }

    private function attendance(User $user, string $state): Attendance
    {
        $day = $state === 'yesterday' ? now()->subDay() : now();
        $shift = Shift::create([
            'user_id' => $user->id,
            'tanggal' => $day->toDateString(),
            'jam_masuk' => '08:00:00',
            'jam_keluar' => '18:00:00',
            'status' => 'aktif',
        ]);
        return Attendance::create([
            'user_id' => $user->id,
            'shift_id' => $shift->id,
            'tanggal' => $day->toDateString(),
            'status' => match ($state) {
                'late' => 'terlambat', 'leave' => 'izin', 'absent' => 'tidak_hadir', default => 'hadir',
            },
            'clock_in' => match ($state) {
                'leave', 'absent', 'no_clock_in' => null,
                'future' => $day->copy()->addHour(),
                'late' => $day->copy()->setTime(8, 15),
                default => $day->copy()->setTime(8, 0),
            },
            'clock_out' => $state === 'closed' ? $day->copy()->setTime(11, 0) : null,
        ]);
    }

    private function payload(Menu $menu): array
    {
        return [
            'nama_pelanggan' => 'Attendance regression',
            'cart' => [['menu_id' => $menu->id, 'qty' => 1]],
            'metode' => 'cash',
            'uang_diterima' => 20000,
            'diskon' => 0,
        ];
    }

    private function businessCounts(): array
    {
        return array_map(fn ($table) => DB::table($table)->count(), [
            'transactions', 'transaction_details', 'payments', 'stock_logs',
        ]);
    }

    public static function deniedStates(): array
    {
        return array_map(fn ($state) => [$state], [
            'none', 'no_clock_in', 'closed', 'leave', 'absent', 'yesterday', 'future', 'other_user',
        ]);
    }

    #[DataProvider('deniedStates')]
    public function test_cashier_without_active_own_attendance_cannot_checkout(string $state): void
    {
        $cashier = User::factory()->create(['role' => 'kasir']);
        $menu = $this->menu();
        $payload = $this->payload($menu);
        if ($state === 'other_user') {
            $other = User::factory()->create(['role' => 'kasir']);
            $attendance = $this->attendance($other, 'active');
            $payload += ['user_id' => $other->id, 'attendance_id' => $attendance->id, 'presensi' => $attendance->id];
        } elseif ($state !== 'none') {
            $this->attendance($cashier, $state);
        }
        $before = $this->businessCounts();
        $this->actingAs($cashier)->postJson('/kasir/checkout?presensi=1', $payload)
            ->assertForbidden()->assertJsonPath('success', false)->assertJsonPath('code', 'ATTENDANCE_REQUIRED');
        $this->assertSame($before, $this->businessCounts());
        $this->assertSame(20, (int) $menu->fresh()->stok);
    }

    public static function allowedStates(): array
    {
        return [['kasir', 'active'], ['kasir', 'late'], ['admin', 'none']];
    }

    #[DataProvider('allowedStates')]
    public function test_authorized_cash_checkout_uses_authenticated_identity(string $role, string $state): void
    {
        $actor = User::factory()->create(['role' => $role]);
        $other = User::factory()->create(['role' => 'kasir']);
        $otherAttendance = $this->attendance($other, 'active');
        if ($state !== 'none') $this->attendance($actor, $state);
        $menu = $this->menu();
        $payload = $this->payload($menu) + ['user_id' => $other->id, 'attendance_id' => $otherAttendance->id];
        $response = $this->actingAs($actor)->postJson('/kasir/checkout', $payload)
            ->assertOk()->assertJsonPath('success', true);
        $this->assertDatabaseHas('transactions', ['id' => $response->json('transaksi_id'), 'user_id' => $actor->id, 'status' => 'success']);
        $this->assertDatabaseHas('payments', ['id' => $response->json('payment_id'), 'payment_status' => 'paid']);
        $this->assertSame(19, (int) $menu->fresh()->stok);
    }

    public function test_guest_cannot_access_pos_or_checkout(): void
    {
        $this->get('/kasir?presensi=4')->assertRedirect('/login');
        $this->postJson('/kasir/checkout', [])->assertUnauthorized();
    }

    public function test_owner_cannot_access_pos_or_checkout(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'owner']));
        $this->get('/kasir?presensi=4')->assertForbidden();
        $this->postJson('/kasir/checkout', [])->assertForbidden();
    }

    public function test_cashier_can_open_pos_for_attendance_before_clock_in(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'kasir']));
        $this->get('/kasir?presensi=1')->assertOk();
        $this->get('/kasir?presensi=4')->assertOk();
    }

    public function test_qris_without_attendance_is_rejected_before_creating_payment(): void
    {
        $cashier = User::factory()->create(['role' => 'kasir']);
        $menu = $this->menu();
        $payload = $this->payload($menu);
        $payload['metode'] = 'qris';
        $before = $this->businessCounts();
        $this->actingAs($cashier)->postJson('/kasir/checkout', $payload)
            ->assertForbidden()->assertJsonPath('code', 'ATTENDANCE_REQUIRED');
        $this->assertSame($before, $this->businessCounts());
        $this->assertSame(20, (int) $menu->fresh()->stok);
    }
}