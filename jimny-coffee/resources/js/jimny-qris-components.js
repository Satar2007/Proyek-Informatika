// Keep server-rendered transaction values literal when used in fixed dialog markup.
function escapeText(value) {
    return String(value).replace(/[&<>"']/g, char => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
    })[char]);
}

function createQris() {
    return {
        status: 'waiting',
        countdown: '',
        interval: null,
        countdownInterval: null,
        paymentId: null, transactionId: null, expiredAt: null, transactionCode: '', totalLabel: '',
        initialized: false,
        isExpired: false,
        isProcessing: false,
        isCancelling: false,
        isChecking: false,

        get statusLabel() {
            const labels = {
                waiting: 'Menunggu Pembayaran',
                paid: 'Pembayaran Berhasil',
                expired: 'Kadaluarsa',
                failed: 'Gagal',
                cancelled: 'Dibatalkan',
            };

            return labels[this.status] || this.status;
        },

        get waiting() { return this.status === 'waiting'; },
        get confirmDisabled() { return this.isProcessing || this.isExpired; },
        get cancelDisabled() { return this.isProcessing || this.isCancelling || this.isExpired; },
        get notProcessing() { return !this.isProcessing; },
        get notCancelling() { return !this.isCancelling; },
        get statusClass() {
            return {
                'bg-[#FFF3E4] text-[#C98A4A]': this.waiting,
                'bg-emerald-50 text-emerald-700': this.status === 'paid',
                'bg-red-50 text-red-700': ['expired', 'failed', 'cancelled'].includes(this.status),
            };
        },
        init() {
            if (this.initialized) return;
            this.initialized = true;
            const data = this.$el.dataset;
            this.paymentId = Number(data.paymentId);
            this.transactionId = Number(data.transactionId);
            this.expiredAt = new Date(data.expiredAt);
            this.transactionCode = data.transactionCode;
            this.totalLabel = data.totalLabel;
            if (![this.paymentId, this.transactionId].every(id => Number.isSafeInteger(id) && id > 0)
                || !Number.isFinite(this.expiredAt.getTime())) {
                this.status = 'failed';
                this.isExpired = true;
                this.countdown = '00:00';
                return;
            }
            this.startCountdown();
            this.startPolling();
        },

        destroy() {
            clearInterval(this.interval);
            clearInterval(this.countdownInterval);
        },
        startCountdown() {
            this.countdownInterval = setInterval(() => {
                const now = new Date();
                const diff = this.expiredAt - now;

                if (diff <= 0) {
                    this.countdown = '00:00';
                    clearInterval(this.countdownInterval);

                    if (this.status === 'waiting') {
                        this.handleExpired();
                    }

                    return;
                }

                const mins = Math.floor(diff / 60000);
                const secs = Math.floor((diff % 60000) / 1000);

                this.countdown = `${String(mins).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
            }, 1000);
        },

        async handleExpired() {
            if (this.isExpired || this.status !== 'waiting') return;

            this.isExpired = true;
            this.countdown = '00:00';

            clearInterval(this.interval);
            clearInterval(this.countdownInterval);

            try {
                const res = await fetch(`/transaksi/${this.transactionId}/expire`, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Accept': 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                    },
                    credentials: 'same-origin',
                });

                if (!res.ok && !res.redirected) {
                    throw new Error('Status expired gagal disimpan.');
                }

                this.status = 'expired';

                await Swal.fire({
                    title: 'Waktu Pembayaran Habis',
                    html: `
                        <p>Transaksi QRIS otomatis ditandai sebagai <strong>expired</strong>.</p>
                        <p style="color: #666; font-size: 14px; margin-top: 8px;">
                            Status expired telah disimpan ke database.
                        </p>
                    `,
                    icon: 'error',
                    confirmButtonText: 'Kembali ke Kasir',
                    confirmButtonColor: '#7B4B2A',
                    allowOutsideClick: false,
                    allowEscapeKey: false,
                });

                window.location.href = '/kasir';
            } catch (e) {
                this.status = 'expired';

                await Swal.fire({
                    title: 'Waktu Pembayaran Habis',
                    html: `
                        <p>Batas waktu pembayaran telah habis.</p>
                        <p style="color: #dc2626; font-size: 14px; margin-top: 8px;">
                            Status expired gagal disimpan otomatis. Silakan cek transaksi dari riwayat.
                        </p>
                    `,
                    icon: 'warning',
                    confirmButtonText: 'Kembali ke Kasir',
                    confirmButtonColor: '#7B4B2A',
                    allowOutsideClick: false,
                    allowEscapeKey: false,
                });

                window.location.href = '/kasir';
            }
        },

        showSuccessModal() {
            Swal.fire({
                title: 'Pembayaran Berhasil',
                html: `


                    <p style="font-size: 18px; font-weight: bold; color: #15803d;">
                        Transaksi Selesai
                    </p>

                    <p style="color: #666; margin-top: 8px;">
                        Terima kasih. Pesanan sedang diproses.
                    </p>

                    <div style="margin-top: 15px; padding: 12px; background: #f0fdf4; border-radius: 12px;">
                        <p style="color: #166534; font-size: 14px;">
                            Silakan tunggu pesanan pelanggan.
                        </p>
                    </div>

                    <p style="color: #666; font-size: 13px; margin-top: 15px;">
                        Pilih aksi berikutnya.
                    </p>
                `,
                icon: 'success',
                showConfirmButton: true,
                confirmButtonText: 'Print Struk',
                confirmButtonColor: '#7B4B2A',
                showDenyButton: true,
                denyButtonText: 'Kembali ke Kasir',
                denyButtonColor: '#6b7280',
                allowOutsideClick: false,
                allowEscapeKey: false,
            }).then((result) => {
                if (result.isConfirmed) {
                    window.location.href = `/payment/struk/${this.paymentId}`;
                } else if (result.isDenied) {
                    window.location.href = '/kasir';
                }
            });
        },

        startPolling() {
            this.interval = setInterval(async () => {
                if (this.status !== 'waiting') {
                    clearInterval(this.interval);
                    return;
                }

                if (this.isChecking) return;
                this.isChecking = true;

                try {
                    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
                    if (!csrfToken) throw new Error('CSRF token tidak tersedia.');

                    const res = await fetch(`/payment/check/${this.paymentId}`, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                        },
                        credentials: 'same-origin',
                        cache: 'no-store',
                    });

                    if (!res.ok) throw new Error(`Status check gagal: HTTP ${res.status}`);

                    const data = await res.json();
                    this.status = data.status || this.status;

                    if (this.status === 'paid') {
                        clearInterval(this.interval);
                        clearInterval(this.countdownInterval);
                        this.showSuccessModal();
                        return;
                    }

                    if (['expired', 'cancelled', 'failed'].includes(this.status)) {
                        clearInterval(this.interval);
                        clearInterval(this.countdownInterval);
                        this.countdown = '00:00';
                    }
                } catch (error) {
                    console.warn('Pemeriksaan status QRIS belum berhasil.', error);
                } finally {
                    this.isChecking = false;
                }
            }, 3000);
        },

        async konfirmasiKembaliKeKasir() {
            const result = await Swal.fire({
                title: 'Kembali ke POS?',
                html: `
                    <div style="text-align: left; line-height: 1.6;">
                        <p>
                            Transaksi QRIS ini akan tetap berstatus <strong>pending/waiting</strong>.
                        </p>

                        <p style="margin-top: 10px; color: #7B4B2A; font-size: 13px;">
                            Gunakan riwayat transaksi atau detail transaksi jika ingin melanjutkan pembayaran, membatalkan, menandai expired, atau menghapus transaksi.
                        </p>
                    </div>
                `,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Ya, Kembali',
                cancelButtonText: 'Tetap di QRIS',
                confirmButtonColor: '#7B4B2A',
                cancelButtonColor: '#6b7280',
                reverseButtons: true,
                focusCancel: true,
            });

            if (result.isConfirmed) {
                window.location.href = '/kasir';
            }
        },

        async batalkanTransaksi() {
            if (this.status !== 'waiting' || this.isExpired) {
                Swal.fire({
                    title: 'Tidak Bisa Dibatalkan',
                    text: 'Transaksi ini sudah tidak berada pada status menunggu pembayaran.',
                    icon: 'warning',
                    confirmButtonColor: '#7B4B2A',
                });
                return;
            }

            const result = await Swal.fire({
                title: 'Batalkan Transaksi?',
                html: `
                    <div style="text-align: left; line-height: 1.6;">
                        <p>
                            Transaksi QRIS ini akan dibatalkan.
                        </p>

                        <div style="padding: 12px; background: #fee2e2; border-radius: 12px; margin-top: 10px;">
                            <p style="margin: 0; font-size: 13px; color: #991b1b;">
                                <strong>Kode Transaksi:</strong><br>
                                ${escapeText(this.transactionCode)}
                            </p>
                            <p style="margin: 8px 0 0; font-size: 13px; color: #991b1b;">
                                <strong>Total:</strong><br>
                                Rp ${escapeText(this.totalLabel)}
                            </p>
                        </div>

                        <p style="margin-top: 12px; color: #dc2626; font-size: 13px; font-weight: 700;">
                            Setelah dibatalkan, status transaksi menjadi cancelled/cancelled dan transaksi tidak dapat dikonfirmasi sebagai pembayaran sukses.
                        </p>
                    </div>
                `,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Ya, Batalkan',
                cancelButtonText: 'Jangan Batalkan',
                confirmButtonColor: '#dc2626',
                cancelButtonColor: '#7B4B2A',
                reverseButtons: true,
                focusCancel: true,
            });

            if (!result.isConfirmed) return;

            this.isCancelling = true;

            try {
                const res = await fetch(`/transaksi/${this.transactionId}/cancel`, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Accept': 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                    },
                    credentials: 'same-origin',
                });

                if (res.ok || res.redirected) {
                    this.status = 'cancelled';

                    clearInterval(this.interval);
                    clearInterval(this.countdownInterval);

                    await Swal.fire({
                        title: 'Transaksi Dibatalkan',
                        text: 'Transaksi QRIS berhasil dibatalkan.',
                        icon: 'success',
                        confirmButtonText: 'Kembali ke Kasir',
                        confirmButtonColor: '#7B4B2A',
                        allowOutsideClick: false,
                        allowEscapeKey: false,
                    });

                    window.location.href = '/kasir';
                } else {
                    this.isCancelling = false;

                    Swal.fire({
                        title: 'Gagal',
                        text: 'Transaksi gagal dibatalkan.',
                        icon: 'error',
                        confirmButtonColor: '#7B4B2A',
                    });
                }
            } catch (e) {
                this.isCancelling = false;

                Swal.fire({
                    title: 'Error',
                    text: 'Terjadi kesalahan saat membatalkan transaksi.',
                    icon: 'error',
                    confirmButtonColor: '#7B4B2A',
                });
            }
        },

        async konfirmasiBayar() {
            if (this.status !== 'waiting' || this.isExpired) {
                Swal.fire({
                    title: 'Tidak Bisa Dikonfirmasi',
                    text: 'Pembayaran ini sudah tidak berada pada status menunggu pembayaran.',
                    icon: 'warning',
                    confirmButtonColor: '#7B4B2A',
                });
                return;
            }

            const result = await Swal.fire({
                title: 'Konfirmasi Pembayaran QRIS?',
                html: `
                    <div style="text-align: left; line-height: 1.6;">
                        <p style="margin-bottom: 10px;">
                            Pastikan pembayaran QRIS pelanggan sudah benar-benar masuk sebelum melanjutkan.
                        </p>

                        <div style="padding: 12px; background: #FFF3E4; border-radius: 12px; margin-top: 10px;">
                            <p style="margin: 0; font-size: 13px; color: #7B4B2A;">
                                <strong>Kode Transaksi:</strong><br>
                                ${escapeText(this.transactionCode)}
                            </p>
                            <p style="margin: 8px 0 0; font-size: 13px; color: #7B4B2A;">
                                <strong>Total:</strong><br>
                                Rp ${escapeText(this.totalLabel)}
                            </p>
                        </div>

                        <p style="margin-top: 12px; color: #dc2626; font-size: 13px; font-weight: 700;">
                            Setelah dikonfirmasi, transaksi akan dianggap lunas, status berubah menjadi success/paid, dan stok menu akan dikurangi.
                        </p>
                    </div>
                `,
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'Ya, Pembayaran Sudah Masuk',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#16a34a',
                cancelButtonColor: '#7B4B2A',
                reverseButtons: true,
                focusCancel: true,
            });

            if (!result.isConfirmed) return;

            this.isProcessing = true;

            try {
                const res = await fetch(`/payment/success/${this.paymentId}`, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Accept': 'application/json',
                    },
                });

                const data = await res.json();

                if (data.success) {
                    this.status = 'paid';

                    clearInterval(this.interval);
                    clearInterval(this.countdownInterval);

                    this.showSuccessModal();
                } else {
                    this.isProcessing = false;

                    Swal.fire({
                        title: 'Gagal',
                        text: data.message || 'Pembayaran gagal dikonfirmasi.',
                        icon: 'error',
                        confirmButtonColor: '#7B4B2A',
                    });
                }
            } catch (e) {
                this.isProcessing = false;

                Swal.fire({
                    title: 'Error',
                    text: 'Terjadi kesalahan saat mengonfirmasi pembayaran.',
                    icon: 'error',
                    confirmButtonColor: '#7B4B2A',
                });
            }
        },
    }
}

export function registerQrisComponents(Alpine) {
    Alpine.data('jimnyQris', createQris);
}
