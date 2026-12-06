<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Menu;
use App\Models\Transaction;
use App\Models\TransactionDetail;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class JsaLiveFactResponderTest extends TestCase
{
    // Standalone SQLite fixture: no production migrations or persistent database.
    protected function setUp(): void
    {
        parent::setUp();
        if (!$this->app->environment('testing')) {
            throw new \RuntimeException('This test requires APP_ENV=testing.');
        }

        config([
            'database.connections.jsa_live_facts_test' => [
                'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
                'foreign_key_constraints' => true,
            ],
            'cache.default' => 'array',
            'session.driver' => 'array',
        ]);
        DB::purge('jsa_live_facts_test');
        DB::setDefaultConnection('jsa_live_facts_test');
        $connection = DB::connection();
        if ($connection->getName() !== 'jsa_live_facts_test'
            || $connection->getDriverName() !== 'sqlite'
            || $connection->getDatabaseName() !== ':memory:') {
            throw new \RuntimeException('Refusing to initialize any persistent database.');
        }

        $schema = $connection->getSchemaBuilder();
        $schema->create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role');
            $table->timestamp('email_verified_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });
        $schema->create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('nama_kategori');
            $table->timestamps();
        });
        $schema->create('menus', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained();
            $table->string('nama_menu');
            $table->string('slug');
            $table->decimal('harga', 14, 2);
            $table->integer('stok');
            $table->boolean('is_active');
            $table->softDeletes();
            $table->timestamps();
        });
        $schema->create('transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained();
            $table->string('kode_transaksi')->unique();
            $table->string('nama_pelanggan');
            $table->string('cashier_name_snapshot')->nullable();
            $table->string('cashier_role_snapshot')->nullable();
            $table->decimal('total', 14, 2);
            $table->decimal('diskon', 14, 2);
            $table->decimal('grand_total', 14, 2);
            $table->string('status');
            $table->string('payment_status');
            $table->string('payment_method');
            $table->timestamps();
        });
        $schema->create('transaction_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_id')->constrained();
            $table->foreignId('menu_id')->constrained();
            $table->integer('qty');
            $table->decimal('harga', 14, 2);
            $table->decimal('subtotal', 14, 2);
            $table->timestamps();
        });
    }

    private function userFor(string $role): User
    {
        return User::create([
            'name' => 'Fixture ' . $role,
            'email' => uniqid('fixture-') . '@example.test',
            'password' => 'fixture-only-password',
            'role' => $role,
        ]);
    }

    private function menu(string $name, int $stock): Menu
    {
        $category = Category::firstOrCreate(['nama_kategori' => 'Coffee']);
        return Menu::create(['category_id' => $category->id, 'nama_menu' => $name, 'slug' => strtolower($name), 'harga' => 10000, 'stok' => $stock, 'is_active' => true]);
    }

    private function sale(User $user, Menu $menu, int $qty, $when): void
    {
        $transaction = Transaction::create([
            'kode_transaksi' => 'TEST-' . uniqid(), 'user_id' => $user->id, 'nama_pelanggan' => 'Uji',
            'total' => $qty * 10000, 'diskon' => 0, 'grand_total' => $qty * 10300,
            'status' => 'success', 'payment_status' => 'paid', 'payment_method' => 'cash', 'created_at' => $when,
        ]);
        TransactionDetail::create(['transaction_id' => $transaction->id, 'menu_id' => $menu->id, 'qty' => $qty, 'harga' => 10000, 'subtotal' => $qty * 10000]);
    }

    public function test_daily_revenue_is_live_and_cashier_scope_is_preserved(): void
    {
        Http::fake();
        $owner = $this->userFor('owner');
        $cashier = $this->userFor('kasir');
        $other = $this->userFor('kasir');
        $menu = $this->menu('Tubruk', 44);
        $this->sale($cashier, $menu, 2, today());
        $this->sale($other, $menu, 3, today());
        $this->sale($cashier, $menu, 8, today()->subDay());
        foreach ([[$owner, 'Rp51.500', 'all_transactions'], [$cashier, 'Rp20.600', 'own_cashier_transactions']] as [$user, $expected, $scope]) {
            foreach (['Berapa total penerimaan termasuk pajak hari ini?', 'penerimaan harian'] as $message) {
                $result = $this->actingAs($user)->postJson('/smart-assistant/ai-chat', ['message' => $message]);
                $result->assertOk()->assertJson(['source' => 'pos_database', 'answer_verified' => true, 'data_source_verified' => true, 'scope' => $scope]);
                $this->assertStringContainsString($expected, $result->json('answer'));
            }
        }
        Http::assertNothingSent();
    }

    public function test_stock_and_ranking_ignore_stale_client_history(): void
    {
        Http::fake();
        $owner = $this->userFor('owner');
        $cashier = $this->userFor('kasir');
        $tubruk = $this->menu('Tubruk', 44);
        $lungo = $this->menu('Lungo', 30);
        $latte = $this->menu('Latte', 25);
        $other = $this->menu('Mocha', 10);
        $this->sale($cashier, $tubruk, 4, now()->subHour());
        $this->sale($cashier, $lungo, 3, now()->subHour());
        $this->sale($cashier, $latte, 2, now()->subHour());
        $this->sale($cashier, $other, 20, now()->subDays(8));
        $history = [['role' => 'assistant', 'content' => 'Tubruk tidak ditemukan.']];
        foreach ([$owner, $cashier] as $user) {
            $this->actingAs($user);
            foreach (['Berapa stok Tubruk saat ini?', 'stok tubruk'] as $message) {
                $stock = $this->postJson('/smart-assistant/ai-chat', ['message' => $message, 'history' => $history]);
                $stock->assertOk()->assertJson(['answer' => 'Stok Tubruk saat ini: 44.', 'answer_verified' => true, 'data_source_verified' => true, 'engine' => 'pos_query:menu_stock']);
            }
            $top = $this->postJson('/smart-assistant/ai-chat', ['message' => 'Apa tiga menu terlaris dalam tujuh hari terakhir?', 'history' => $history]);
            $top->assertOk()->assertJson(['answer_verified' => true, 'engine' => 'pos_query:top_menu_7d']);
            $this->assertStringContainsString('1. Tubruk (4 porsi); 2. Lungo (3 porsi); 3. Latte (2 porsi)', $top->json('answer'));
            $this->assertStringNotContainsString('Mocha', $top->json('answer'));
        }
        Http::assertNothingSent();
    }
}
