// CSP-compatible native actions. Only static, developer-defined markup is used.
(() => {
    'use strict';

    const konfigurasi = {
        cancel: {
            title: 'Batalkan Transaksi?',
            html: `
                <p>Apakah Anda yakin ingin membatalkan transaksi ini?</p>
                <p style="margin-top: 8px; color: #7B4B2A; font-size: 13px;">
                    Status transaksi akan berubah menjadi <strong>dibatalkan</strong>.
                </p>
            `,
            icon: 'warning',
            confirmButtonText: 'Ya, Batalkan',
            confirmButtonColor: '#7B4B2A',
        },
        expire: {
            title: 'Tandai Expired?',
            html: `
                <p>Apakah Anda yakin ingin menandai transaksi ini sebagai expired?</p>
                <p style="margin-top: 8px; color: #7B4B2A; font-size: 13px;">
                    Gunakan aksi ini jika waktu pembayaran QRIS sudah habis.
                </p>
            `,
            icon: 'warning',
            confirmButtonText: 'Ya, Expired',
            confirmButtonColor: '#C98A4A',
        },
        delete: {
            title: 'Hapus Transaksi?',
            html: `
                <p>Apakah Anda yakin ingin menghapus transaksi ini?</p>
                <p style="margin-top: 8px; color: #dc2626; font-size: 13px; font-weight: 700;">
                    Data transaksi, detail item, dan payment akan ikut dihapus. Aksi ini tidak bisa dibatalkan.
                </p>
            `,
            icon: 'error',
            confirmButtonText: 'Ya, Hapus',
            confirmButtonColor: '#dc2626',
        },
    };
    const pending = new WeakSet();

    document.addEventListener('click', (event) => {
        if (event.defaultPrevented) return;
        const button = event.target?.closest?.('button[data-jimny-print]');
        if (button && !button.disabled) {
            event.preventDefault();
            window.print();
        }
    });

    document.addEventListener('submit', async (event) => {
        if (event.defaultPrevented) return;
        const form = event.target;
        if (!(form instanceof HTMLFormElement)) return;

        if (form.hasAttribute('data-jimny-confirm')) {
            if (!window.confirm(form.dataset.jimnyConfirm)) event.preventDefault();
            return;
        }

        if (!form.hasAttribute('data-jimny-transaction-action')) return;
        event.preventDefault();
        const tipe = form.dataset.jimnyTransactionAction;
        if (!Object.hasOwn(konfigurasi, tipe) || pending.has(form)) return;

        const opsi = konfigurasi[tipe];
        pending.add(form);
        try {
            if (typeof window.Swal?.fire !== 'function') return;
            const confirmed = (await window.Swal.fire({
                ...opsi,
                showCancelButton: true,
                cancelButtonText: 'Batal',
                cancelButtonColor: '#6b7280',
                reverseButtons: true,
            })).isConfirmed === true;
            if (confirmed) HTMLFormElement.prototype.submit.call(form);
        } catch {
            // A failed dialog must not submit a transaction.
        } finally {
            pending.delete(form);
        }
    }, true);

    if (document.body?.hasAttribute('data-jimny-auto-print')) {
        const printReceipt = () => window.setTimeout(() => window.print(), 500);
        if (document.readyState === 'complete') printReceipt();
        else window.addEventListener('load', printReceipt, { once: true });
    }
})();
