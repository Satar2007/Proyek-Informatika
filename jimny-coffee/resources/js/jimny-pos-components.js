function createPos() {
    return {
        menuIndex: [],
        routes: {},
        checkoutBusy: false,
        pendingCheckout: null,
        posRole: '',
        attendanceReady: false,
        attendanceLoading: false,
        attendanceMutationBusy: false,
        attendanceRequestId: 0,
        page: 1, pageSize: 15, gridColumns: 5, gridRows: 3,
        recentItem: null, notice: '', feedbackTimer: null,
        resizeObserver: null, layoutFrame: null, fullscreen: false, fullscreenListener: null,
        get fullscreenLabel() { return this.fullscreen ? 'Keluar layar penuh' : 'Layar penuh'; },
        get noShift() { return !this.shift; },
        get shiftStartLabel() { return this.formatJam(this.shift?.jam_masuk); },
        get shiftEndLabel() { return this.formatJam(this.shift?.jam_keluar); },
        get attendanceLabel() { return this.statusLabel(this.attendance?.status); },
        get attendanceBlocked() { return ['izin', 'tidak_hadir'].includes(this.attendance?.status); },
        get clockInDisabled() { return !this.shift || !!this.clockInTime || this.attendanceBlocked; },
        get clockOutDisabled() { return !this.clockInTime || !!this.clockOutTime || this.attendanceBlocked; },
        get leaveDisabled() { return ['hadir', 'terlambat', 'izin', 'tidak_hadir'].includes(this.attendance?.status); },
        get cartCount() { return this.cart.reduce((n, item) => n + item.qty, 0); },
        get cartEmpty() { return this.cart.length === 0; },
        get cartHasItems() { return !this.cartEmpty; },
        get attendanceCheckoutAllowed() {
            if (this.posRole === 'admin') return true;
            return this.posRole === 'kasir' && this.attendanceReady
                && !this.attendanceLoading && !this.attendanceMutationBusy
                && ['hadir', 'terlambat'].includes(this.attendance?.status)
                && typeof this.clockInTime === 'string'
                && /^\d{2}:\d{2}:\d{2}$/.test(this.clockInTime)
                && this.clockOutTime === null;
        },
        get attendanceCheckoutBlocked() { return !this.attendanceCheckoutAllowed; },
        get attendanceRefreshDisabled() { return this.attendanceLoading || this.attendanceMutationBusy; },
        get attendanceCheckoutMessage() {
            if (this.attendanceLoading || this.attendanceMutationBusy) return 'Memeriksa status presensi...';
            if (!this.attendanceReady) return 'Status presensi belum terverifikasi. Periksa ulang.';
            if (this.attendance?.status === 'izin') return 'Checkout tidak tersedia saat berstatus izin.';
            if (this.attendance?.status === 'tidak_hadir') return 'Checkout tidak tersedia saat berstatus alfa.';
            if (this.clockOutTime) return 'Anda sudah clock-out. Checkout tidak tersedia.';
            return 'Silakan clock-in terlebih dahulu sebelum melakukan pembayaran.';
        },
        get checkoutDisabled() { return this.cartEmpty || this.checkoutBusy || this.attendanceCheckoutBlocked; },
        get subtotalLabel() { return 'Rp ' + this.formatRupiah(this.subtotal); },
        get taxLabel() { return 'Rp ' + this.formatRupiah(this.pajak); },
        get totalLabel() { return 'Rp ' + this.formatRupiah(this.grandTotal); },
        get catalogStyle() { return { '--catalog-cols': this.gridColumns, '--catalog-rows': this.gridRows }; },
        get noVisibleMenus() { return !this.hasVisibleMenus(); },
        get pageSummary() {
            const count = this.filteredMenus.length;
            return count ? (this.pageStart + 1) + '–' + Math.min(this.pageStart + this.pageSize, count) + ' dari ' + count + ' menu' : '0 menu';
        },
        get pageLabel() { return this.page + ' / ' + this.pageCount; },
        get hasPages() { return this.pageCount > 1; },
        get firstPage() { return this.page <= 1; },
        get lastPage() { return this.page >= this.pageCount; },
        previousPage() { if (!this.firstPage) this.page--; },
        nextPage() { if (!this.lastPage) this.page++; },
        resetSearch() { this.search = ''; this.selectedCategory = ''; this.page = 1; },
        focusMenuSearch() { this.$refs.menuSearch?.focus(); },
        closePresensi() { this.$refs.presensiDialog.close(); },
        closePresensiBackdrop(event) { if (event.target === this.$refs.presensiDialog) this.closePresensi(); },
        clockInFromDialog() { if (!this.clockInDisabled) { this.closePresensi(); return this.clockIn(); } },
        clockOutFromDialog() { if (!this.clockOutDisabled) { this.closePresensi(); return this.clockOut(); } },
        leaveFromDialog() { if (!this.leaveDisabled) { this.closePresensi(); return this.ajukanIzin(); } },
        checkoutCash() { return this.checkout('cash'); },
        checkoutQris() { return this.checkout('qris'); },
        get filteredMenus() {
            return this.menuIndex.filter(m => (!this.selectedCategory || m.category === this.selectedCategory) && m.name.includes(this.search.toLowerCase().trim()));
        },
        get pageCount() { return Math.max(1, Math.ceil(this.filteredMenus.length / this.pageSize)); },
        get pageStart() { return (this.page - 1) * this.pageSize; },
        get visibleMenuIds() { return this.filteredMenus.slice(this.pageStart, this.pageStart + this.pageSize).map(m => m.id); },
        hasVisibleMenus() { return this.filteredMenus.length > 0; },
        fitCatalog() {
            const grid = this.$refs.productGrid;
            if (!grid) return;
            const desktop = window.matchMedia('(min-width: 1024px)').matches;
            this.gridColumns = desktop ? Math.min(5, Math.max(1, Math.floor((grid.clientWidth + 12) / 192))) : (grid.clientWidth > 650 ? 3 : 2);
            this.gridRows = desktop ? Math.min(3, Math.max(1, Math.floor((grid.clientHeight + 12) / 250))) : 3;
            this.pageSize = this.gridColumns * this.gridRows;
            this.page = Math.min(this.page, this.pageCount);
        },
        feedback(id, message) {
            clearTimeout(this.feedbackTimer);
            this.recentItem = id;
            this.notice = message;
            this.feedbackTimer = setTimeout(() => { this.recentItem = null; this.notice = ''; }, 1400);
        },
        openPresensi() {
            if (!this.$refs.presensiDialog.open) this.$refs.presensiDialog.showModal();
            this.loadAttendanceStatus();
        },
        async toggleFullscreen() {
            try {
                if (document.fullscreenElement) await document.exitFullscreen();
                else await document.documentElement.requestFullscreen();
            } catch (e) { this.feedback(null, 'Layar penuh tidak tersedia di browser ini.'); }
        },
        destroy() {
            this.resizeObserver?.disconnect();
            cancelAnimationFrame(this.layoutFrame);
            clearTimeout(this.feedbackTimer);
            document.removeEventListener('fullscreenchange', this.fullscreenListener);
        },
        search: '',
        selectedCategory: '',
        namaPelanggan: '',
        cart: [],

        shift: null,
        attendance: null,
        clockInTime: null,
        clockOutTime: null,

        async init() {
            const data = this.$root.dataset;
            this.menuIndex = JSON.parse(data.menuIndex);
            this.posRole = data.posRole;
            this.routes = {
                attendanceStatus: data.attendanceStatus,
                clockIn: data.clockIn,
                clockOut: data.clockOut,
                leave: data.leave,
                checkout: data.checkout,
            };
            this.$watch('search', () => { this.page = 1; });
            this.$watch('selectedCategory', () => { this.page = 1; });
            this.fullscreenListener = () => { this.fullscreen = !!document.fullscreenElement; };
            document.addEventListener('fullscreenchange', this.fullscreenListener);
            this.$nextTick(() => {
                this.fitCatalog();
                this.resizeObserver = new ResizeObserver(() => {
                    cancelAnimationFrame(this.layoutFrame);
                    this.layoutFrame = requestAnimationFrame(() => this.fitCatalog());
                });
                this.resizeObserver.observe(this.$refs.productGrid);
                if (new URLSearchParams(window.location.search).get('presensi') === '1') this.openPresensi();
                else this.focusCustomerName();
            });
            await this.loadAttendanceStatus();
        },

        focusCustomerName() {
            this.$nextTick(() => this.$refs.customerNameInput?.focus());
        },

        startNewOrder() {
            this.cart = [];
            this.namaPelanggan = '';
            this.search = '';
            this.selectedCategory = '';
            this.page = 1;
            this.focusCustomerName();
        },

        async loadAttendanceStatus() {
            const requestId = ++this.attendanceRequestId;
            this.attendanceLoading = true;
            this.attendanceReady = false;
            try {
                const response = await fetch(this.routes.attendanceStatus, {
                    headers: { Accept: 'application/json' },
                    cache: 'no-store',
                });
                if (!response.ok) throw new Error('Attendance status unavailable');
                const data = await response.json();
                const validTime = value => value === null ||
                    (typeof value === 'string' && /^(?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d$/.test(value));
                if (!data || !Object.hasOwn(data, 'attendance') || !Object.hasOwn(data, 'shift')
                    || (data.attendance !== null && (typeof data.attendance !== 'object'
                        || !['hadir', 'terlambat', 'izin', 'tidak_hadir'].includes(data.attendance.status)))
                    || !validTime(data.clock_in) || !validTime(data.clock_out)) {
                    throw new Error('Invalid attendance status');
                }
                if (requestId !== this.attendanceRequestId) return false;
                this.shift = data.shift;
                this.attendance = data.attendance;
                this.clockInTime = data.clock_in;
                this.clockOutTime = data.clock_out;
                this.attendanceReady = true;
                return true;
            } catch (e) {
                if (requestId === this.attendanceRequestId) {
                    this.shift = null;
                    this.attendance = null;
                    this.clockInTime = null;
                    this.clockOutTime = null;
                }
                return false;
            } finally {
                if (requestId === this.attendanceRequestId) this.attendanceLoading = false;
            }
        },
        async verifyAttendanceBeforePayment() {
            if (this.posRole === 'admin') return true;
            if (this.attendanceMutationBusy || !(await this.loadAttendanceStatus())
                || !this.attendanceCheckoutAllowed) {
                await Swal.fire({ titleText: 'Presensi diperlukan', text: this.attendanceCheckoutMessage, icon: 'warning' });
                return false;
            }
            return true;
        },
        invalidateAttendanceOnDenial(data) {
            if (data.code === 'ATTENDANCE_REQUIRED' && this.posRole !== 'admin') {
                ++this.attendanceRequestId;
                this.attendanceLoading = false;
                this.attendanceReady = false;
            }
        },

        statusLabel(status) {
            const labels = {
                hadir: 'Hadir',
                terlambat: 'Terlambat',
                izin: 'Izin',
                tidak_hadir: 'Alfa',
            };

            return labels[status] || '-';
        },

        formatJam(value) {
            if (!value) return '-';
            return value.substring(0, 5);
        },

        async clockIn() {
            const result = await Swal.fire({
                title: 'Mulai Presensi?',
                html: `
                    <p>Apakah Anda yakin ingin melakukan <strong>Clock In</strong> sekarang?</p>
                    <p style="margin-top: 8px; color: #7B4B2A; font-size: 13px;">
                        Jam masuk presensi akan tercatat sesuai waktu saat ini.
                    </p>
                `,
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'Ya, Clock In',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#16a34a',
                cancelButtonColor: '#7B4B2A',
                reverseButtons: true,
            });

            if (!result.isConfirmed) {
                return;
            }

            if (this.attendanceMutationBusy) return;
            this.attendanceMutationBusy = true;
            this.attendanceReady = false;
            ++this.attendanceRequestId;
            this.attendanceLoading = false;
            try {
                const response = await fetch(this.routes.clockIn, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                });

                const data = await response.json();

                if (data.success) {
                    await Swal.fire({ titleText: 'Berhasil', text: data.message, icon: 'success' });
                } else {
                    Swal.fire({ titleText: 'Gagal', text: data.message, icon: 'error' });
                }
            } catch (e) {
                Swal.fire('Error', 'Terjadi kesalahan saat clock in.', 'error');
            } finally {
                await this.loadAttendanceStatus();
                this.attendanceMutationBusy = false;
            }
        },

        async clockOut() {
            const result = await Swal.fire({
                title: 'Akhiri Shift?',
                html: `
                    <p>Apakah Anda yakin ingin melakukan <strong>Clock Out</strong> sekarang?</p>
                    <p style="margin-top: 8px; color: #7B4B2A; font-size: 13px;">
                        Jam pulang presensi akan tercatat sesuai waktu saat ini.
                    </p>
                `,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Ya, Clock Out',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#C98A4A',
                cancelButtonColor: '#7B4B2A',
                reverseButtons: true,
            });

            if (!result.isConfirmed) {
                return;
            }

            if (this.attendanceMutationBusy) return;
            this.attendanceMutationBusy = true;
            this.attendanceReady = false;
            ++this.attendanceRequestId;
            this.attendanceLoading = false;
            try {
                const response = await fetch(this.routes.clockOut, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                });

                const data = await response.json();

                if (data.success) {
                    await Swal.fire({ titleText: 'Berhasil', text: data.message, icon: 'success' });
                } else {
                    Swal.fire({ titleText: 'Gagal', text: data.message, icon: 'error' });
                }
            } catch (e) {
                Swal.fire('Error', 'Terjadi kesalahan saat clock out.', 'error');
            } finally {
                await this.loadAttendanceStatus();
                this.attendanceMutationBusy = false;
            }
        },

        async ajukanIzin() {
            const { value: alasan } = await Swal.fire({
                title: 'Ajukan Izin',
                input: 'textarea',
                inputLabel: 'Alasan izin',
                inputPlaceholder: 'Contoh: sakit, urusan keluarga, dan lain-lain',
                inputAttributes: {
                    maxlength: 500,
                },
                showCancelButton: true,
                confirmButtonText: 'Kirim Izin',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#7B4B2A',
                inputValidator: (value) => {
                    if (!value || !value.trim()) {
                        return 'Alasan izin wajib diisi.';
                    }
                }
            });

            if (!alasan) return;

            if (this.attendanceMutationBusy) return;
            this.attendanceMutationBusy = true;
            this.attendanceReady = false;
            ++this.attendanceRequestId;
            this.attendanceLoading = false;
            try {
                const response = await fetch(this.routes.leave, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: JSON.stringify({
                        tanggal: new Date().toISOString().slice(0, 10),
                        alasan: alasan,
                    }),
                });

                const data = await response.json();

                if (data.success) {
                    await Swal.fire({ titleText: 'Berhasil', text: data.message, icon: 'success' });
                } else {
                    Swal.fire({ titleText: 'Gagal', text: data.message, icon: 'error' });
                }
            } catch (e) {
                Swal.fire('Error', 'Terjadi kesalahan saat mengajukan izin.', 'error');
            } finally {
                await this.loadAttendanceStatus();
                this.attendanceMutationBusy = false;
            }
        },

        get subtotal() {
            return this.cart.reduce((sum, item) => sum + (item.harga * item.qty), 0);
        },

        get pajak() {
            return Math.round(this.subtotal * 0.03);
        },

        get grandTotal() {
            return this.subtotal + this.pajak;
        },

        tambahCart(id, nama, harga, stok, source = null) {
            const existing = this.cart.find(i => i.id === id);

            if (existing) {
                if (existing.qty < stok) {
                    existing.qty++;
                    this.feedback(id, nama + ' ditambahkan');
                    window.PosMotion?.flyToCart(source, document.getElementById('order-cart'));
                } else {
                    Swal.fire('Stok Habis', 'Qty melebihi stok tersedia', 'warning');
                }
            } else {
                this.cart.push({ id, nama, harga, qty: 1, stok });
                this.feedback(id, nama + ' ditambahkan');
                    window.PosMotion?.flyToCart(source, document.getElementById('order-cart'));
            }
        },

        tambahQty(id) {
            const item = this.cart.find(i => i.id === id);

            if (item && item.qty < item.stok) {
                item.qty++;
                this.feedback(id, 'Jumlah ' + item.nama + ': ' + item.qty);
            } else {
                Swal.fire('Stok Habis', 'Qty melebihi stok tersedia', 'warning');
            }
        },

        kurangiQty(id) {
            const item = this.cart.find(i => i.id === id);

            if (item && item.qty > 1) {
                item.qty--;
                this.feedback(id, 'Jumlah ' + item.nama + ': ' + item.qty);
            } else {
                this.konfirmasiHapusItem(item);
            }
        },

        hapusItem(id) {
            this.cart = this.cart.filter(i => i.id !== id);
        },

        async konfirmasiHapusItem(item) {
            if (!item) {
                return;
            }

            const result = await Swal.fire({
                title: 'Hapus Item?',
                html: `
                    <p>Apakah Anda yakin ingin menghapus <strong>${this.escapeHtml(item.nama)}</strong> dari pesanan?</p>
                    <p style="margin-top: 8px; color: #7B4B2A; font-size: 13px;">
                        Item ini akan dihapus dari keranjang.
                    </p>
                `,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Ya, Hapus',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#dc2626',
                cancelButtonColor: '#7B4B2A',
                reverseButtons: true,
            });

            if (result.isConfirmed) {
                this.hapusItem(item.id);

                Swal.fire({
                    title: 'Item Dihapus',
                    text: `${item.nama} berhasil dihapus dari pesanan.`,
                    icon: 'success',
                    timer: 1200,
                    showConfirmButton: false,
                });
            }
        },

        async konfirmasiHapusSemuaPesanan() {
            if (this.cart.length === 0) {
                return;
            }

            const result = await Swal.fire({
                title: 'Hapus Semua Pesanan?',
                html: `
                    <p>Apakah Anda yakin ingin menghapus semua pesanan?</p>
                    <p style="margin-top: 8px; color: #7B4B2A; font-size: 13px;">
                        Semua item di keranjang akan dihapus dan aksi ini tidak bisa dibatalkan.
                    </p>
                `,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Ya, Hapus',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#dc2626',
                cancelButtonColor: '#7B4B2A',
                reverseButtons: true,
            });

            if (result.isConfirmed) {
                this.cart = [];

                Swal.fire({
                    title: 'Berhasil',
                    text: 'Semua pesanan berhasil dihapus.',
                    icon: 'success',
                    timer: 1500,
                    showConfirmButton: false,
                });
            }
        },

        formatRupiah(num) {
            return num.toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        },

        escapeHtml(value) {
            return String(value).replace(/[&<>"']/g, char => ({
                '&': '&amp;', '<': '&lt;', '>': '&gt;',
                '"': '&quot;', "'": '&#39;',
            })[char]);
        },

        // Keep the key and exact payload while the result of a request is uncertain.
        // Scope is this POS page; do not silently submit a different order after a lost response.
        async submitCheckout(payload) {
            const body = JSON.stringify(payload);
            if (this.pendingCheckout && this.pendingCheckout.body !== body) {
                return { success: false, message: 'Hasil checkout sebelumnya belum pasti. Ulangi pesanan yang sama atau periksa riwayat transaksi sebelum memulai ulang.' };
            }
            const retry = this.pendingCheckout !== null;
            if (!retry) {
                this.pendingCheckout = { body, key: globalThis.crypto.randomUUID() };
            }
            const response = await fetch(this.routes.checkout, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    'Idempotency-Key': this.pendingCheckout.key,
                },
                body,
            });
            const data = await response.json();
            if (data.success === true && response.ok !== false) {
                this.pendingCheckout = null;
            } else if (!retry && [403, 422].includes(response.status) && data.success !== true) {
                // A first, explicit application rejection can be corrected with a new order key.
                // After a lost response, never clear the pending key on an error.
                this.pendingCheckout = null;
            }
            return data;
        },

        async checkout(metode) {
            if (this.checkoutDisabled) return;
            this.checkoutBusy = true;
            try {
                await this.prosesCheckout(metode);
            } finally {
                this.checkoutBusy = false;
            }
        },

        async prosesCheckout(metode) {
            if (this.attendanceCheckoutBlocked) return;
            if (!this.namaPelanggan.trim()) {
                await Swal.fire('Perhatian', 'Nama pelanggan wajib diisi!', 'warning');
                this.focusCustomerName();
                return;
            }

            if (metode === 'cash') {
                const pelanggan = this.namaPelanggan;
                const pelangganAman = this.escapeHtml(pelanggan);
                const grandTotal = this.grandTotal;

                const { value: uangDiterima } = await Swal.fire({
                    title: 'Pembayaran Cash',
                    html: `
                        <p style="margin-bottom: 10px;">Pelanggan: <strong>${pelangganAman}</strong></p>
                        <p style="margin-bottom: 10px;">Total: <strong>Rp ${this.formatRupiah(grandTotal)}</strong></p>
                        <input id="uang-input" type="number" class="swal2-input" placeholder="Masukkan jumlah uang" min="${grandTotal}">
                    `,
                    confirmButtonText: 'Proses',
                    confirmButtonColor: '#16a34a',
                    showCancelButton: true,
                    cancelButtonText: 'Batal',
                    didOpen: () => {
                        document.getElementById('uang-input').focus();
                    },
                    preConfirm: () => {
                        const val = parseInt(document.getElementById('uang-input').value);

                        if (!val || val < grandTotal) {
                            Swal.showValidationMessage('Uang tidak cukup!');
                            return false;
                        }

                        return val;
                    }
                });

                if (!uangDiterima) return;
                if (!(await this.verifyAttendanceBeforePayment())) return;

                const kembalian = uangDiterima - grandTotal;

                try {
                    const data = await this.submitCheckout({
                        nama_pelanggan: pelanggan,
                        cart: this.cart.map(i => ({ menu_id: i.id, qty: i.qty })),
                        metode: 'cash',
                        uang_diterima: uangDiterima,
                    });
                    this.invalidateAttendanceOnDenial(data);

                    if (data.success) {
                        this.cart = [];
                        this.namaPelanggan = '';

                        const selesai = await Swal.fire({
                            title: 'Pembayaran Berhasil',
                            html: `

                                <p style="font-size: 16px; font-weight: bold; color: #15803d;">Transaksi Selesai!</p>

                                <div style="margin-top: 15px; padding: 15px; background: #f0fdf4; border-radius: 8px;">
                                    <div style="display: flex; justify-content: space-between; margin-bottom: 8px;">
                                        <span>Pelanggan</span>
                                        <strong>${pelangganAman}</strong>
                                    </div>

                                    <div style="display: flex; justify-content: space-between; margin-bottom: 8px;">
                                        <span>Total</span>
                                        <strong>Rp ${this.formatRupiah(grandTotal)}</strong>
                                    </div>

                                    <div style="display: flex; justify-content: space-between; margin-bottom: 8px;">
                                        <span>Uang Diterima</span>
                                        <strong>Rp ${this.formatRupiah(uangDiterima)}</strong>
                                    </div>

                                    <div style="display: flex; justify-content: space-between; border-top: 1px solid #86efac; padding-top: 8px;">
                                        <span style="font-weight: bold;">Kembalian</span>
                                        <strong style="color: #15803d; font-size: 18px;">Rp ${this.formatRupiah(kembalian)}</strong>
                                    </div>
                                </div>

                                <p style="color: #666; font-size: 13px; margin-top: 15px;">
                                    Cetak struk atau langsung mulai pesanan berikutnya.
                                </p>
                            `,
                            icon: 'success',
                            showConfirmButton: true,
                            confirmButtonText: 'Cetak Struk',
                            confirmButtonColor: '#7B4B2A',
                            showDenyButton: true,
                            denyButtonText: 'Pesanan Baru',
                            denyButtonColor: '#6b7280',
                            allowOutsideClick: false,
                            allowEscapeKey: false,
                        });

                        if (selesai.isConfirmed) {
                            window.location.href = `/payment/struk/${data.payment_id}`;
                        } else if (selesai.isDenied) {
                            this.startNewOrder();
                        }
                    } else {
                        Swal.fire({ titleText: 'Error', text: data.message, icon: 'error' });
                    }
                } catch (e) {
                    Swal.fire('Error', 'Hasil pembayaran belum pasti. Jangan buat pesanan baru; ulangi checkout yang sama atau periksa riwayat transaksi.', 'error');
                }

            } else {
                const pelanggan = this.namaPelanggan;
                const pelangganAman = this.escapeHtml(pelanggan);

                const result = await Swal.fire({
                    title: 'Konfirmasi Pembayaran QRIS',
                    html: `
                        <p>Pelanggan: <strong>${pelangganAman}</strong></p>
                        <p>Total: <strong>Rp ${this.formatRupiah(this.grandTotal)}</strong></p>
                    `,
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonText: 'Lanjut',
                    cancelButtonText: 'Batal',
                    confirmButtonColor: '#7B4B2A',
                });

                if (!result.isConfirmed) return;
                if (!(await this.verifyAttendanceBeforePayment())) return;

                try {
                    const data = await this.submitCheckout({
                        nama_pelanggan: pelanggan,
                        cart: this.cart.map(i => ({ menu_id: i.id, qty: i.qty })),
                        metode: 'qris',
                    });
                    this.invalidateAttendanceOnDenial(data);

                    if (data.success) {
                        this.cart = [];
                        this.namaPelanggan = '';
                        window.location.href = `/payment/${data.payment_id}`;
                    } else {
                        Swal.fire({ titleText: 'Error', text: data.message, icon: 'error' });
                    }
                } catch (e) {
                    Swal.fire('Error', 'Hasil pembayaran belum pasti. Jangan buat pesanan baru; ulangi checkout yang sama atau periksa riwayat transaksi.', 'error');
                }
            }
        }
    }
}

// Child providers read the server-rendered data as values, not executable expressions.
export function registerPosComponents(Alpine) {
    Alpine.data('jimnyPos', createPos);
    Alpine.data('jimnyPosCategory', () => ({
        categoryId: '',
        init() { this.categoryId = this.$el.dataset.categoryId; },
        get categorySelected() { return this.selectedCategory === this.categoryId; },
        get categoryClass() {
            if (!this.categorySelected) return 'border border-[#D9B08C] bg-white text-[#7B4B2A] hover:bg-[#F8F5F0]';
            return this.categoryId ? 'border-[#4B2E1F] bg-[#4B2E1F] text-white shadow-sm' : 'bg-[#4B2E1F] text-white';
        },
        selectCategory() { this.selectedCategory = this.categoryId; this.page = 1; },
    }));
    Alpine.data('jimnyPosProduct', () => ({
        productId: null, productName: '', productPrice: 0, productStock: 0,
        init() {
            const data = this.$el.dataset;
            this.productId = Number(data.productId);
            this.productName = data.productName;
            this.productPrice = Number(data.productPrice);
            this.productStock = Number(data.productStock);
        },
        get productVisible() { return this.visibleMenuIds.includes(this.productId); },
        get productClass() { return { 'just-added': this.recentItem === this.productId }; },
        get productPlus() { return this.recentItem === this.productId ? '✓' : '+'; },
        addProduct(event) {
            if (event.currentTarget.disabled || !Number.isSafeInteger(this.productId) || this.productId <= 0
                || !Number.isFinite(this.productPrice) || this.productPrice < 0
                || !Number.isSafeInteger(this.productStock) || this.productStock <= 0) return;
            return this.tambahCart(this.productId, this.productName, this.productPrice, this.productStock, event.currentTarget);
        },
    }));
    Alpine.data('jimnyPosCartRow', () => ({
        get rowClass() { return { 'just-added': this.recentItem === this.item.id }; },
        get itemPriceLabel() { return 'Rp ' + this.formatRupiah(this.item.harga); },
        get itemTotalLabel() { return 'Rp ' + this.formatRupiah(this.item.harga * this.item.qty); },
        get decreaseLabel() { return 'Kurangi jumlah ' + this.item.nama; },
        get increaseLabel() { return 'Tambah jumlah ' + this.item.nama; },
        get increaseDisabled() { return this.item.qty >= this.item.stok; },
        get increaseTitle() { return this.increaseDisabled ? 'Jumlah sudah mencapai stok tersedia' : 'Tambah jumlah'; },
        removeCartItem() { return this.konfirmasiHapusItem(this.item); },
        decreaseCartItem() { return this.kurangiQty(this.item.id); },
        increaseCartItem() { if (!this.increaseDisabled) return this.tambahQty(this.item.id); },
    }));
}
