<?php

namespace App\Http\Controllers;

use App\Models\Transaction;
use Illuminate\Contracts\Cache\LockTimeoutException;
use App\Services\StockReservationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class TransactionController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:success,pending,cancelled,expired'],
            'metode' => ['nullable', 'in:cash,qris'],
            'tanggal_mulai' => ['nullable', 'date'],
            'tanggal_akhir' => ['nullable', 'date', 'after_or_equal:tanggal_mulai'],
        ]);

        $filters['q'] = trim((string) ($filters['q'] ?? ''));

        $applyScopeAndFilters = function ($query, bool $includeStatus = true) use ($user, $filters) {
            if ($user->role === 'kasir') {
                $query->where('user_id', $user->id);
            }

            if ($filters['q'] !== '') {
                $keyword = $filters['q'];

                $query->where(function ($subQuery) use ($keyword) {
                    $subQuery
                        ->where('kode_transaksi', 'like', '%' . $keyword . '%')
                        ->orWhere('nama_pelanggan', 'like', '%' . $keyword . '%');

                    if (ctype_digit($keyword)) {
                        $subQuery->orWhere('transactions.id', (int) $keyword);
                    }
                });
            }

            if (!empty($filters['metode'])) {
                $query->where('payment_method', $filters['metode']);
            }

            // Keep the existing date validation and legacy behavior for non-ISO inputs.
            // ISO date bounds can use the created_at index without wrapping the column.
            if (!empty($filters['tanggal_mulai'])) {
                $startDate = $filters['tanggal_mulai'];
                if (preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $startDate)) {
                    $query->where('created_at', '>=', $startDate . ' 00:00:00');
                } else {
                    $query->whereDate('created_at', '>=', $startDate);
                }
            }

            if (!empty($filters['tanggal_akhir'])) {
                $endDate = $filters['tanggal_akhir'];
                if (preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $endDate) && $endDate !== '9999-12-31') {
                    // UTC is used only for calendar arithmetic, not for timezone conversion.
                    $exclusiveEnd = (new \DateTimeImmutable($endDate, new \DateTimeZone('UTC')))
                        ->modify('+1 day')->format('Y-m-d');
                    $query->where('created_at', '<', $exclusiveEnd . ' 00:00:00');
                } else {
                    $query->whereDate('created_at', '<=', $endDate);
                }
            }

            if ($includeStatus && !empty($filters['status'])) {
                $query->where('status', $filters['status']);
            }

            return $query;
        };

        $query = $applyScopeAndFilters(
            Transaction::with(['user', 'details.menu', 'payment'])
        )->latest();

        // Kartu ringkasan mengikuti scope, pencarian, metode, dan rentang tanggal.
        // Filter status sengaja tidak diterapkan ke kartu agar distribusi status tetap informatif.
        $statsQuery = $applyScopeAndFilters(Transaction::query(), false);

        $transactionStats = [
            'success' => (clone $statsQuery)
                ->where('status', 'success')
                ->count(),

            'pending' => (clone $statsQuery)
                ->where('status', 'pending')
                ->count(),

            'failed' => (clone $statsQuery)
                ->whereIn('status', ['cancelled', 'expired'])
                ->count(),
        ];

        $transaksis = $query
            ->paginate(20)
            ->withQueryString();

        return view(
            'transaksi.index',
            compact('transaksis', 'transactionStats', 'filters')
        );
    }

    public function show($id)
    {
        $user = auth()->user();

        $query = Transaction::with(['user', 'details.menu', 'payment']);

        if ($user->role === 'kasir') {
            $query->where('user_id', $user->id);
        }

        $transaksi = $query->findOrFail($id);

        return view('transaksi.show', compact('transaksi'));
    }

    public function cancel($id): RedirectResponse
    {
        $user = auth()->user();

        $query = Transaction::with('payment');

        if ($user->role === 'kasir') {
            $query->where('user_id', $user->id);
        }

        $transaksi = $query->findOrFail($id);

        if ($transaksi->payment_method === 'qris') {
            $paymentId = (int) ($transaksi->payment?->id ?? 0);

            if ($paymentId <= 0) {
                return back()->with(
                    'error',
                    'Data pembayaran QRIS tidak ditemukan.'
                );
            }

            try {
                // Token creation, cancellation and automatic expiry share
                // the same cache lock backend and payment-specific key.
                return Cache::store(
                    config('midtrans.lock_store', config('cache.default'))
                )
                    ->lock(
                        'midtrans:snap-token:' . $paymentId,
                        (int) config('midtrans.lock_seconds', 180)
                    )
                    ->block(10, fn () => $this->cancelQrisWithLock($id, $user));
            } catch (LockTimeoutException $e) {
                return back()->with(
                    'error',
                    'Pembayaran sedang diproses oleh permintaan lain. Tunggu sebentar lalu muat ulang halaman.'
                );
            }
        }

        // Pertahankan alur pembatalan transaksi non-QRIS.
        if (
            $transaksi->payment_status === 'paid'
            || $transaksi->status === 'success'
        ) {
            return back()->with(
                'error',
                'Transaksi yang sudah lunas tidak bisa dibatalkan.'
            );
        }

        DB::transaction(function () use ($transaksi) {
            $transaksi->update([
                'status' => 'cancelled',
                'payment_status' => 'cancelled',
            ]);

            if ($transaksi->payment) {
                $transaksi->payment->update([
                    'payment_status' => 'cancelled',
                ]);
            }
        });

        return redirect()
            ->route('transaksi.show', $transaksi->id)
            ->with('success', 'Transaksi berhasil dibatalkan.');
    }

    /**
     * QRIS cancellation runs while holding the same distributed lock used
     * by Snap-token creation and automatic expiry.
     *
     * Network calls remain outside DB transactions. Local state is only
     * finalized after Midtrans status is checked again and row identity
     * is revalidated under database locks.
     */
    private function cancelQrisWithLock($id, $user): RedirectResponse
    {
        $query = Transaction::with('payment');

        if ($user->role === 'kasir') {
            $query->where('user_id', $user->id);
        }

        $transaksi = $query->findOrFail($id);

        try {
            // Pembatalan QRIS diizinkan pada Sandbox maupun Production.
            // Status lokal hanya diubah setelah pembatalan sesi/transaksi
            // dikonfirmasi oleh Midtrans pada alur di bawah.
            $payment = $transaksi->payment;

            if (!$payment || $payment->metode !== 'qris') {
                return back()->with(
                    'error',
                    'Data pembayaran QRIS tidak ditemukan.'
                );
            }

            if (
                $transaksi->status !== 'pending'
                || !in_array(
                    $transaksi->payment_status,
                    ['unpaid', 'waiting'],
                    true
                )
                || $payment->payment_status !== 'waiting'
            ) {
                return back()->with(
                    'error',
                    'Transaksi tidak lagi menunggu pembayaran.'
                );
            }

            // An unresolved remote attempt must not be cancelled locally.
            // Polling can still reconcile a verified remote terminal status.
            if ($payment->hasUnresolvedSnapAttempt()) {
                return back()->with('error', 'Status sesi Midtrans belum pasti. Periksa status pembayaran sebelum membatalkan.');
            }

            // KASUS 1: Belum pernah meminta Snap Token.
            // Tidak ada permintaan pembatalan ke Midtrans.
            if (blank($payment->midtrans_snap_token)) {
                $hasil = DB::transaction(function () use ($id, $user) {
                    $p = \App\Models\Payment::where(
                        'transaction_id',
                        $id
                    )
                        ->lockForUpdate()
                        ->first();

                    $q = Transaction::whereKey($id)
                        ->lockForUpdate();

                    if ($user->role === 'kasir') {
                        $q->where('user_id', $user->id);
                    }

                    $t = $q->firstOrFail();

                    if (
                        !$p
                        || $p->metode !== 'qris'
                        || $p->payment_status !== 'waiting'
                        || $t->status !== 'pending'
                        || !in_array(
                            $t->payment_status,
                            ['unpaid', 'waiting'],
                            true
                        )
                    ) {
                        return [
                            'ok' => false,
                            'message' => 'Status transaksi sudah berubah.',
                        ];
                    }

                    // Token bisa saja dibuat oleh permintaan lain
                    // ketika kasir menekan tombol Batalkan.
                    if (filled($p->midtrans_snap_token) || $p->hasUnresolvedSnapAttempt()) {
                        return [
                            'ok' => false,
                            'message' => 'Snap Token baru saja dibuat. Muat ulang halaman lalu coba pembatalan kembali.',
                        ];
                    }

                    app(StockReservationService::class)->release((int) $t->id);

                    $p->update([
                        'payment_status' => 'cancelled',
                    ]);

                    $t->update([
                        'status' => 'cancelled',
                        'payment_status' => 'cancelled',
                    ]);

                    return [
                        'ok' => true,
                        'message' => 'Transaksi QRIS berhasil dibatalkan.',
                    ];
                }, 3);

                if (!$hasil['ok']) {
                    return back()->with('error', $hasil['message']);
                }

                return redirect()
                    ->route('transaksi.show', $id)
                    ->with('success', $hasil['message']);
            }

            // KASUS 2: Snap Token sudah tersedia.
            // Simpan identitas awal untuk divalidasi kembali saat
            // pembaruan database dilakukan.
            $tokenAwal = $payment->midtrans_snap_token;
            $orderIdAwal = $payment->external_id;
            $nominalAwal = (float) $transaksi->grand_total;

            $midtrans = app(\App\Services\MidtransService::class);

            // PENTING: seluruh panggilan jaringan Midtrans berada
            // DI LUAR DB::transaction() dan database lock.
            $remote = $midtrans->ambilStatus($payment);
            $sesiDibatalkan = false;

            if ($remote === null) {
                // Status API belum menemukan transaksi pembayaran.
                // Pembatalan sesi harus dikonfirmasi oleh Midtrans.
                $sesiDibatalkan = $midtrans
                    ->batalkanSesiSnap($payment, true);

                if (!$sesiDibatalkan) {
                    return back()->with(
                        'error',
                        'Midtrans belum mengonfirmasi pembatalan sesi Snap. Status SATAR tidak diubah.'
                    );
                }

                // Periksa lagi setelah sesi Snap dibatalkan.
                $remote = $midtrans->ambilStatus($payment);
            } else {
                // Jangan mengirim pembatalan untuk respons yang
                // identitas atau nominalnya berbeda.
                if (
                    (string) ($remote->order_id ?? '') !== $orderIdAwal
                    || !is_numeric($remote->gross_amount ?? null)
                    || (float) $remote->gross_amount !== $nominalAwal
                ) {
                    return back()->with(
                        'error',
                        'Identitas atau nominal pembayaran Midtrans tidak sesuai.'
                    );
                }

                $statusRemote = strtolower(
                    (string) ($remote->transaction_status ?? '')
                );

                if ($statusRemote === 'pending') {
                    // SDK cancel() mengembalikan kode status,
                    // bukan objek dengan transaction_status.
                    //
                    // Jika permintaan mengalami kendala setelah
                    // diproses oleh Midtrans, Status API tetap
                    // diperiksa ulang.
                    try {
                        $midtrans->batalkanTransaksiMidtrans($payment);
                    } catch (\Throwable $e) {
                            report($e);
                        }

                        $remote = $midtrans->ambilStatus($payment);
                    }
                    // Jika status sebelumnya sudah cancel atau expire,
                    // tidak perlu mengirim permintaan pembatalan lagi.
                }

                // Tentukan status akhir berdasarkan respons Midtrans.
                if ($remote === null) {
                    if (!$sesiDibatalkan) {
                        return back()->with(
                            'error',
                            'Status akhir pembatalan belum dapat diverifikasi.'
                        );
                    }

                    // Sesi Snap telah dikonfirmasi batal dan Status API
                    // masih belum menemukan transaksi pembayaran.
                    $statusLokalBaru = 'cancelled';
                } else {
                    if (
                        (string) ($remote->order_id ?? '') !== $orderIdAwal
                        || !is_numeric($remote->gross_amount ?? null)
                        || (float) $remote->gross_amount !== $nominalAwal
                    ) {
                        return back()->with(
                            'error',
                            'Identitas atau nominal pembayaran akhir tidak sesuai.'
                        );
                    }

                    $statusAkhir = strtolower(
                        (string) ($remote->transaction_status ?? '')
                    );

                    $statusLokalBaru = match ($statusAkhir) {
                        'cancel' => 'cancelled',
                        'expire' => 'expired',
                        default => null,
                    };

                    if ($statusLokalBaru === null) {
                        return back()->with(
                            'error',
                            'Midtrans sekarang berstatus '
                                . ($statusAkhir ?: 'unknown')
                                . '. Pembatalan belum dikonfirmasi. Periksa status pembayaran.'
                        );
                    }
                }

                // Kunci database HANYA untuk memvalidasi ulang
                // dan menyimpan status lokal.
                $hasil = DB::transaction(function () use (
                    $id,
                    $user,
                    $tokenAwal,
                    $orderIdAwal,
                    $nominalAwal,
                    $statusLokalBaru
                ) {
                    $p = \App\Models\Payment::where(
                        'transaction_id',
                        $id
                    )
                        ->lockForUpdate()
                        ->first();

                    $q = Transaction::whereKey($id)
                        ->lockForUpdate();

                    if ($user->role === 'kasir') {
                        $q->where('user_id', $user->id);
                    }

                    $t = $q->firstOrFail();

                    if (
                        !$p
                        || $p->metode !== 'qris'
                        || $p->payment_status !== 'waiting'
                        || $t->status !== 'pending'
                        || !in_array(
                            $t->payment_status,
                            ['unpaid', 'waiting'],
                            true
                        )
                        || $p->midtrans_snap_token !== $tokenAwal
                        || $p->external_id !== $orderIdAwal
                        || (float) $t->grand_total !== $nominalAwal
                    ) {
                        return [
                            'ok' => false,
                            'message' => 'Data lokal berubah saat status Midtrans diperiksa. Tidak ada status yang ditimpa.',
                        ];
                    }

                    app(StockReservationService::class)->release((int) $t->id);

                    $p->update([
                        'payment_status' => $statusLokalBaru,
                    ]);

                    $t->update([
                        'status' => $statusLokalBaru,
                        'payment_status' => $statusLokalBaru,
                    ]);

                    return [
                        'ok' => true,
                        'message' => $statusLokalBaru === 'cancelled'
                            ? 'Pembatalan QRIS telah dikonfirmasi Midtrans dan dicatat di SATAR.'
                            : 'Pembayaran telah kedaluwarsa di Midtrans. Status SATAR diperbarui.',
                    ];
                }, 3);

                if (!$hasil['ok']) {
                    return back()->with('error', $hasil['message']);
                }

                return redirect()
                    ->route('transaksi.show', $id)
                    ->with('success', $hasil['message']);
        } catch (\Throwable $e) {
            report($e);

            return back()->with(
                'error',
                'Pembatalan atau pemeriksaan status Midtrans mengalami kendala. Status SATAR belum dipastikan berubah. Periksa status pembayaran sebelum mencoba lagi.'
            );
        }
    }

    public function expire($id): RedirectResponse
    {
        $user = auth()->user();

        $query = Transaction::with('payment');

        if ($user->role === 'kasir') {
            $query->where('user_id', $user->id);
        }

        $transaksi = $query->findOrFail($id);

        // Status kedaluwarsa QRIS harus mengikuti status dari Midtrans.
        if ($transaksi->payment_method === 'qris') {
            return back()->with(
                'error',
                'Kedaluwarsa QRIS sementara dinonaktifkan selama integrasi Midtrans.'
            );
        }

        if ($transaksi->payment_status === 'paid' || $transaksi->status === 'success') {
            return back()->with('error', 'Transaksi yang sudah lunas tidak bisa ditandai expired.');
        }

        DB::transaction(function () use ($transaksi) {
            $transaksi->update([
                'status' => 'expired',
                'payment_status' => 'expired',
            ]);

            if ($transaksi->payment) {
                $transaksi->payment->update([
                    'payment_status' => 'expired',
                ]);
            }
        });

        return redirect()
            ->route('transaksi.show', $transaksi->id)
            ->with('success', 'Transaksi berhasil ditandai expired.');
    }

    public function destroy($id): RedirectResponse
    {
        $user = auth()->user();

        $query = Transaction::with(['payment', 'details']);

        if ($user->role === 'kasir') {
            $query->where('user_id', $user->id);
        }

        $transaksi = $query->findOrFail($id);

        // Jangan hapus transaksi yang mungkin masih diproses Midtrans.
        if ($transaksi->payment_method === 'qris') {
            return back()->with(
                'error',
                'Penghapusan QRIS sementara dinonaktifkan selama integrasi Midtrans.'
            );
        }

        if ($transaksi->payment_status === 'paid' || $transaksi->status === 'success') {
            return back()->with('error', 'Transaksi yang sudah lunas tidak boleh dihapus.');
        }

        DB::transaction(function () use ($transaksi) {
            if ($transaksi->payment) {
                $transaksi->payment->delete();
            }

            $transaksi->details()->delete();
            $transaksi->delete();
        });

        return redirect()
            ->route('transaksi.index')
            ->with('success', 'Transaksi berhasil dihapus.');
    }
}