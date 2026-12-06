<?php

namespace App\Http\Controllers;

use App\Support\SqlErrorMessage;

use App\Models\Attendance;
use App\Models\User;
use App\Models\Menu;
use App\Models\Category;
use App\Services\TransactionService;
use App\Services\PaymentService;
use App\Services\StockService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class KasirController extends Controller
{
    protected TransactionService $transactionService;
    protected PaymentService $paymentService;
    protected StockService $stockService;

    public function __construct(
        TransactionService $transactionService,
        PaymentService $paymentService,
        StockService $stockService
    ) {
        $this->transactionService = $transactionService;
        $this->paymentService = $paymentService;
        $this->stockService = $stockService;
    }

    public function index(Request $request)
    {
        $categories = Category::all();

        $query = Menu::with('category')
            ->where('is_active', true);

        if ($request->category_id) {
            $query->where('category_id', $request->category_id);
        }

        if ($request->search) {
            $query->where('nama_menu', 'like', '%' . $request->search . '%');
        }

        $menus = $query->get();

        return view('kasir.index', compact('menus', 'categories'));
    }

    public function checkout(Request $request)
    {
        $validated = $request->validate([
            'nama_pelanggan' => 'required|string|max:255',
            'cart'           => 'required|array',
            'cart.*.menu_id' => 'required|integer|min:1|exists:menus,id',
            'diskon'         => 'nullable|integer|min:0',
            'cart.*.qty'     => 'required|integer|min:1',
            'metode'         => 'nullable|in:cash,qris',
            'uang_diterima'  => 'nullable|integer|min:0',
        ]);

        // Optional for legacy API clients; the POS always sends a key.
        $key = $request->header('Idempotency-Key');
        if ($key !== null && (!is_string($key) || !preg_match('/\A[A-Za-z0-9_-]{16,128}\z/', $key))) {
            return response()->json(['success' => false, 'code' => 'INVALID_IDEMPOTENCY_KEY',
                'message' => 'Kunci checkout tidak valid.'], 422);
        }
        $keyHash = $key === null ? null : hash('sha256', $key);
        // Only validated, business-relevant values contribute to the digest.
        $payloadHash = $keyHash === null ? null : hash('sha256', json_encode([
            'nama_pelanggan' => $validated['nama_pelanggan'],
            'cart' => array_values(array_map(fn ($item) => [(int) $item['menu_id'], (int) $item['qty']], $validated['cart'])),
            'diskon' => (int) ($validated['diskon'] ?? 0),
            'metode' => $validated['metode'] ?? 'qris',
            'uang_diterima' => ($validated['metode'] ?? 'qris') === 'cash' ? (int) ($validated['uang_diterima'] ?? 0) : null,
        ], JSON_THROW_ON_ERROR));

        // Retry the entire cash checkout if its database transaction deadlocks.
        $checkoutAttempts = ($validated['metode'] ?? 'qris') === 'cash' ? 3 : 1;

        try {
            $result = DB::transaction(function () use ($request, $keyHash, $payloadHash) {
                // Serialize checkout with account changes and clock-out.
                // Never trust a client-supplied attendance ID or user ID.
                $actor = User::whereKey($request->user()->id)->lockForUpdate()->first();
                if (!$actor || !in_array($actor->role, ['kasir', 'admin'], true)) {
                    return null;
                }

                if ($actor->role === 'kasir') {
                    $now = now();
                    $attendance = Attendance::where('user_id', $actor->id)
                        ->whereDate('tanggal', $now->toDateString())
                        ->lockForUpdate()
                        ->first();

                    if (!$attendance
                        || !in_array($attendance->status, ['hadir', 'terlambat'], true)
                        || !$attendance->clock_in
                        || !$attendance->clock_in->isSameDay($now)
                        || $attendance->clock_in->greaterThan($now)
                        || $attendance->clock_out !== null) {
                        return null;
                    }
                }

                // The existing user-row lock serializes concurrent requests by this actor.
                // Use a locking read so a retry sees the committed receipt even at REPEATABLE READ.
                if ($keyHash !== null) {
                    $receipt = DB::table('checkout_idempotencies')
                        ->where('actor_id', $actor->id)->where('key_hash', $keyHash)
                        ->lockForUpdate()->first();
                    if ($receipt) {
                        if (!hash_equals($receipt->payload_hash, $payloadHash)) {
                            return ['key_conflict' => true];
                        }
                        return json_decode($receipt->response, true, 512, JSON_THROW_ON_ERROR);
                    }
                }

                $metode = $request->metode ?? 'qris';

                $transaksi = $this->transactionService->buatTransaksi(
                    $request->cart,
                    auth()->id(),
                    $request->diskon ?? 0,
                    $metode,
                    $request->nama_pelanggan
                );

                $payment = $this->paymentService->buatPayment($transaksi, $metode);

                if ($metode === 'cash') {
                    $uangDiterima = (int) $request->uang_diterima;
                    $grandTotal = (int) $transaksi->grand_total;

                    if ($uangDiterima <= 0) {
                        throw new \Exception('Uang diterima wajib diisi untuk pembayaran cash.');
                    }

                    if ($uangDiterima < $grandTotal) {
                        throw new \Exception('Uang diterima tidak boleh kurang dari total pembayaran.');
                    }

                    $kembalian = $uangDiterima - $grandTotal;

                    $transaksi->load('details.menu');

                    foreach ($transaksi->details as $detail) {
                        $this->stockService->kurangiStok(
                            $detail->menu,
                            $detail->qty,
                            auth()->id(),
                            'Penjualan cash - Transaksi #' . $transaksi->id
                        );
                    }

                    $payment->update([
                        'payment_status' => 'paid',
                        'uang_diterima'  => $uangDiterima,
                        'kembalian'      => $kembalian,
                        'paid_at'        => now(),
                    ]);

                    $transaksi->update([
                        'status'         => 'success',
                        'payment_status' => 'paid',
                        'paid_at'        => now(),
                    ]);
                } else {
                    $payment->update([
                        'uang_diterima' => null,
                        'kembalian'     => null,
                    ]);
                }

                $receiptData = [
                    'transaksi_id' => $transaksi->id,
                    'payment_id'   => $payment->id,
                    'grand_total'  => $transaksi->grand_total,
                    'uang_diterima'=> $payment->uang_diterima,
                    'kembalian'    => $payment->kembalian,
                ];

                if ($keyHash !== null) {
                    DB::table('checkout_idempotencies')->insert([
                        'actor_id' => $actor->id,
                        'key_hash' => $keyHash,
                        'payload_hash' => $payloadHash,
                        'response' => json_encode($receiptData, JSON_THROW_ON_ERROR),
                        'created_at' => now(),
                    ]);
                }

                return $receiptData;
            }, $checkoutAttempts);

            if ($result === null) {
                return response()->json([
                    'success' => false,
                    'code' => 'ATTENDANCE_REQUIRED',
                    'message' => 'Checkout ditolak. Kasir harus clock in hari ini dan belum clock out.',
                ], 403);
            }

            if (isset($result['key_conflict'])) {
                return response()->json(['success' => false, 'code' => 'IDEMPOTENCY_CONFLICT',
                    'message' => 'Kunci checkout sudah digunakan untuk pesanan berbeda.'], 409);
            }

            return response()->json([
                'success'       => true,
                'transaksi_id'  => $result['transaksi_id'],
                'payment_id'    => $result['payment_id'],
                'grand_total'   => $result['grand_total'],
                'uang_diterima' => $result['uang_diterima'],
                'kembalian'     => $result['kembalian'],
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => SqlErrorMessage::forUser($e),
            ], 422);
        }
    }
}