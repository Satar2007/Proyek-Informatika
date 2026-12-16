@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-5xl space-y-6"
    x-data="jimnyQris"
    data-payment-id="{{ $payment->id }}"
    data-transaction-id="{{ $payment->transaction->id }}"
    data-expired-at="{{ $payment->expired_at }}"
    data-transaction-code="{{ $payment->transaction->kode_transaksi }}"
    data-total-label="{{ number_format($payment->transaction->grand_total, 0, ',', '.') }}">

    {{-- Header --}}
    <div class="page-lead flex flex-col gap-4 md:flex-row md:items-end md:justify-between">
        <div>
            <div class="inline-flex items-center gap-2 rounded-full border border-[#D9B08C] bg-white px-3 py-1 text-xs font-black uppercase tracking-wider text-[#7B4B2A] shadow-sm">
                Pembayaran
            </div>

            <h1 class="mt-4 text-3xl font-black tracking-tight text-[#4B2E1F]">
                Pembayaran QRIS
            </h1>

            <p class="mt-2 max-w-2xl text-sm font-semibold text-[#7B4B2A]/80">
                Scan QRIS {{ config('jimny_brand.name') }}, lalu konfirmasi setelah pembayaran diterima.
            </p>
        </div>

        <button type="button" @click="konfirmasiKembaliKeKasir"
            class="inline-flex items-center justify-center rounded-2xl border border-[#D9B08C] bg-white px-5 py-3 text-sm font-black text-[#7B4B2A] shadow-sm transition hover:bg-[#F8F5F0] hover:text-[#4B2E1F]">
            Kembali ke Kasir
        </button>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-[1fr_380px]">
        {{-- QRIS Card --}}
        <div class="overflow-hidden rounded-3xl border border-[#D9B08C]/60 bg-white shadow-sm shadow-[#4B2E1F]/5">
            <div class="border-b border-[#E8D8C7] bg-gradient-to-br from-white to-[#F8F5F0] px-6 py-5">
                <h2 class="text-lg font-black text-[#4B2E1F]">
                    Scan QRIS
                </h2>
                <p class="mt-1 text-sm font-semibold text-[#7B4B2A]/75">
                    Gunakan mobile banking atau e-wallet yang mendukung QRIS.
                </p>
            </div>

            <div class="flex flex-col items-center p-8">
                <div class="rounded-[2rem] border border-[#D9B08C]/70 bg-[#FFFDF9] p-6 shadow-inner">
                    <div class="rounded-3xl bg-white p-5 shadow-sm ring-1 ring-[#E8D8C7]">
                        <img
                            src="{{ asset('images/qris-asli.jpeg') }}"
                            alt="QRIS {{ config('jimny_brand.name') }}"
                            class="h-auto w-[300px] max-w-full rounded-2xl object-contain"
                        >
                    </div>
                </div>

                <p class="mt-4 max-w-md text-center text-xs font-semibold leading-relaxed text-[#7B4B2A]/70">
                    QRIS ini menggunakan kode QR toko. Pastikan nominal yang dibayar sesuai dengan total transaksi.
                </p>

                {{-- Status --}}
                <div class="mt-6">
                    <span class="inline-flex rounded-full px-4 py-2 text-sm font-black"
                        :class="statusClass"
                        x-text="statusLabel">
                    </span>
                </div>

                {{-- Countdown batas waktu QRIS --}}
                <div class="mt-6 text-center">
                    <p class="text-xs font-black uppercase tracking-wider text-[#7B4B2A]/70">
                        Batas Waktu Pembayaran
                    </p>

                    <p class="mt-2 text-4xl font-black text-red-600" x-text="countdown"></p>

                    <p class="mt-2 text-sm font-semibold text-[#7B4B2A]/75">
                        Konfirmasi pembayaran setelah pelanggan membayar.
                    </p>
                </div>

            </div>
        </div>

        {{-- Detail Payment --}}
        <div class="space-y-6">
            <div class="overflow-hidden rounded-3xl border border-[#D9B08C]/60 bg-white shadow-sm shadow-[#4B2E1F]/5">
                <div class="border-b border-[#E8D8C7] bg-gradient-to-br from-white to-[#F8F5F0] px-6 py-5">
                    <h2 class="text-lg font-black text-[#4B2E1F]">
                        Detail Transaksi
                    </h2>
                    <p class="mt-1 text-sm font-semibold text-[#7B4B2A]/75">
                        Informasi pembayaran pelanggan.
                    </p>
                </div>

                <div class="space-y-5 p-6">
                    <div class="rounded-2xl border border-[#E8D8C7] bg-[#FFFDF9] p-4">
                        <p class="text-xs font-black uppercase tracking-wider text-[#7B4B2A]/70">
                            Kode Transaksi
                        </p>
                        <p class="mt-1 font-mono text-sm font-black text-[#4B2E1F]">
                            {{ $payment->transaction->kode_transaksi }}
                        </p>
                    </div>

                    <div class="rounded-2xl border border-[#E8D8C7] bg-[#FFFDF9] p-4">
                        <p class="text-xs font-black uppercase tracking-wider text-[#7B4B2A]/70">
                            Pelanggan
                        </p>
                        <p class="mt-1 font-black text-[#4B2E1F]">
                            {{ $payment->transaction->nama_pelanggan ?? 'Umum' }}
                        </p>
                    </div>

                    <div class="rounded-2xl border border-[#E8D8C7] bg-[#FFFDF9] p-4">
                        <p class="text-xs font-black uppercase tracking-wider text-[#7B4B2A]/70">
                            Metode
                        </p>
                        <span class="mt-2 inline-flex rounded-full bg-[#F1E5D8] px-3 py-1 text-xs font-black uppercase text-[#7B4B2A]">
                            QRIS
                        </span>
                    </div>

                    <div class="rounded-3xl border border-[#F2D6B5] bg-[#FFF3E4] p-5">
                        <p class="text-xs font-black uppercase tracking-wider text-[#C98A4A]">
                            Total Pembayaran
                        </p>
                        <p class="mt-2 text-3xl font-black text-[#7B4B2A]">
                            Rp {{ number_format($payment->transaction->grand_total, 0, ',', '.') }}
                        </p>
                    </div>
                </div>
            </div>

            {{-- Actions --}}
            <div class="rounded-3xl border border-[#D9B08C]/60 bg-white p-6 shadow-sm shadow-[#4B2E1F]/5">
                <h3 class="font-black text-[#4B2E1F]">
                    Aksi Pembayaran
                </h3>

                <div class="mt-4 space-y-3">
                    <button @click="konfirmasiBayar" x-show="waiting"
                        :disabled="confirmDisabled"
                        class="w-full rounded-2xl bg-emerald-600 px-5 py-3 text-sm font-black text-white shadow-sm transition hover:bg-emerald-700 active:scale-[0.98] disabled:cursor-not-allowed disabled:bg-[#E8D8C7] disabled:text-[#7B4B2A]/50">
                        <span x-show="notProcessing">Konfirmasi Sudah Dibayar</span>
                        <span x-show="isProcessing">Memproses...</span>
                    </button>

                    <button type="button" @click="konfirmasiKembaliKeKasir"
                        class="flex w-full items-center justify-center rounded-2xl border border-[#D9B08C] bg-white px-5 py-3 text-sm font-black text-[#7B4B2A] shadow-sm transition hover:bg-[#F8F5F0] hover:text-[#4B2E1F]">
                        Kembali ke Kasir
                    </button>
                </div>

                <p class="mt-4 text-xs font-semibold leading-relaxed text-[#7B4B2A]/70">
                    Karena memakai QRIS toko statis, sistem tidak menerima callback otomatis. Pastikan pembayaran sudah masuk sebelum menekan tombol konfirmasi.
                </p>

                <div x-show="waiting" class="mt-5 border-t border-red-100 pt-5">
                    <div class="rounded-2xl border border-red-100 bg-red-50/60 p-4">
                        <h4 class="text-sm font-black text-red-700">
                            Zona Berbahaya
                        </h4>

                        <p class="mt-1 text-xs font-semibold leading-relaxed text-red-700/80">
                            Gunakan hanya jika pelanggan batal membayar atau transaksi salah dibuat.
                        </p>

                        <button type="button" @click="batalkanTransaksi"
                            :disabled="cancelDisabled"
                            class="mt-3 w-full rounded-2xl bg-red-600 px-5 py-3 text-sm font-black text-white shadow-sm transition hover:bg-red-700 active:scale-[0.98] disabled:cursor-not-allowed disabled:bg-red-200 disabled:text-red-700/60">
                            <span x-show="notCancelling">Batalkan Transaksi</span>
                            <span x-show="isCancelling">Membatalkan...</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
