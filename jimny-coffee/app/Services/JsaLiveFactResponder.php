<?php

namespace App\Services;

use App\Models\Menu;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Support\SecurityEvent;
use App\Support\SecurityEventLogger;

/** Narrow, read-only POS questions. Never use client history as factual input. */
final class JsaLiveFactResponder
{
    public function respond(Request $request, string $message): ?array
    {
        $role = (string) $request->user()?->role;
        if ($request->boolean('simulation_mode') || !in_array($role, ['owner', 'admin', 'kasir'], true)) {
            return null;
        }
        $text = trim(preg_replace('/\s+/u', ' ', $message) ?? $message);
        // A repeated, identical question (e.g. double paste) is still one question.
        if (preg_match('/^(.+\?)\s*\1$/iu', $text, $duplicate)) {
            $text = $duplicate[1];
        }
        $text = rtrim($text, " \t\r\n?!.");
        $intent = null;
        $menu = null;
        if (preg_match('/^penerimaan\s+harian$/iu', $text)
            || preg_match('/^(?:berapa\s+)?(?:total\s+)?(?:penerimaan(?:\s+termasuk\s+pajak)?|omzet|pendapatan|penjualan(?:\s+sebelum\s+pajak)?)\s+hari\s+ini$/iu', $text)) {
            $intent = 'today';
        } elseif (preg_match('/^(?:(?:berapa|cek|lihat)\s+)?(?:jumlah\s+)?stok\s+(.+?)(?:\s+(?:saat\s+ini|sekarang|hari\s+ini))?$/iu', $text, $matches)) {
            $menu = trim($matches[1]);
            // Do not reinterpret general stock advice as a named product.
            if (!preg_match('/^(?:apa|semua|yang|minimum|menipis|habis|rendah|perlu|kritis|menu|aman|tersedia|terendah|untuk\s+restok)\b/iu', $menu)) {
                $intent = 'stock';
            }
        } elseif (preg_match('/^(?:apa(?:kah)?\s+|sebutkan\s+|tampilkan\s+)?(?:tiga|3)\s+menu\s+(?:terlaris|paling\s+laku)\s+(?:dalam\s+)?(?:tujuh|7)\s+hari\s+terakhir$/iu', $text)) {
            $intent = 'top';
        }
        if ($intent === null) {
            return null;
        }

        try {
            $scope = $role === 'kasir' ? 'own_cashier_transactions' : 'all_transactions';
            $now = now();
            $transactions = DB::table('transactions')->where('status', 'success')->where('payment_status', 'paid');
            if ($role === 'kasir') {
                $transactions->where('user_id', (int) $request->user()->id);
            }
            if ($intent === 'today') {
                $day = $now->copy()->startOfDay();
                $row = $transactions->where('created_at', '>=', $day)->where('created_at', '<', $day->copy()->addDay())
                    ->selectRaw('COUNT(*) AS receipts, COALESCE(SUM(total - diskon), 0) AS sales, COALESCE(SUM(grand_total), 0) AS collected')->first();
                $answer = 'Data POS ' . ($role === 'kasir' ? 'akun Kasir ini' : 'seluruh transaksi') . ' pada ' . $day->toDateString()
                    . ': penjualan sebelum pajak Rp' . number_format((float) $row->sales, 0, ',', '.')
                    . '; penerimaan termasuk pajak Rp' . number_format((float) $row->collected, 0, ',', '.')
                    . '; transaksi sukses dan lunas ' . (int) $row->receipts . '.';
                return $this->verified($answer, $role === 'kasir' ? 'cashier_today' : 'owner_today', $scope) + ['date' => $day->toDateString()];
            }
            if ($intent === 'stock') {
                $items = Menu::query()->where('is_active', true)
                    ->whereRaw('LOWER(nama_menu) = ?', [mb_strtolower($menu)])
                    ->orderBy('id')->limit(2)->get(['nama_menu', 'stok']);
                if ($items->count() !== 1) {
                    return ['answer' => $items->isEmpty() ? 'Nama menu aktif tidak ditemukan secara persis. Coba tulis nama sesuai POS.' : 'Ada beberapa menu dengan nama tersebut. Nama menu perlu diperjelas.', 'source' => 'pos_database', 'mode' => 'pos', 'engine' => 'pos_query:menu_stock', 'answer_verified' => false, 'fallback' => false, 'scope' => 'active_menu_stock'];
                }
                $item = $items->first();
                return $this->verified('Stok ' . $item->nama_menu . ' saat ini: ' . (int) $item->stok . '.', 'menu_stock', 'active_menu_stock');
            }
            // Same rolling seven-day window as the POS insights, with an upper bound.
            $from = $now->copy()->subDays(7);
            $ids = $transactions->where('created_at', '>=', $from)->where('created_at', '<=', $now)->select('id');
            $ranking = DB::table('transaction_details')->join('menus', 'transaction_details.menu_id', '=', 'menus.id')
                ->whereIn('transaction_details.transaction_id', $ids)
                ->select('menus.id', 'menus.nama_menu')->selectRaw('SUM(transaction_details.qty) AS total_terjual')
                ->groupBy('menus.id', 'menus.nama_menu')->orderByDesc('total_terjual')->orderBy('menus.id')->limit(3)->get();
            $label = 'Menu terlaris 7 hari terakhir (' . $from->format('Y-m-d H:i') . ' sampai ' . $now->format('Y-m-d H:i') . ', ' . ($role === 'kasir' ? 'akun Kasir ini' : 'seluruh transaksi') . '): ';
            $answer = $ranking->isEmpty() ? $label . 'belum ada transaksi sukses dan lunas.' : $label . $ranking->values()->map(fn ($item, $i) => ($i + 1) . '. ' . $item->nama_menu . ' (' . (int) $item->total_terjual . ' porsi)')->implode('; ') . '.';
            return $this->verified($answer, 'top_menu_7d', $scope);
        } catch (\Throwable $e) {
            SecurityEventLogger::recordAuthenticated(SecurityEvent::AiDataUnavailable, $request);
            return ['answer' => 'Data POS gagal dibaca. Nilai belum dapat dipastikan; jangan diasumsikan nol.', 'source' => 'unavailable', 'mode' => 'pos', 'engine' => 'laravel_fallback', 'answer_verified' => false, 'fallback' => true];
        }
    }

    private function verified(string $answer, string $engine, string $scope): array
    {
        return ['answer' => $answer, 'source' => 'pos_database', 'mode' => 'pos', 'engine' => 'pos_query:' . $engine, 'answer_verified' => true, 'data_source_verified' => true, 'fallback' => false, 'scope' => $scope];
    }
}
