@extends('layouts.app')

@section('content')
<div class="pos-workspace" x-data="jimnyPos" @open-presensi.window="openPresensi"
    data-menu-index="{{ json_encode($menus->map(fn ($m) => ['id' => (int) $m->id, 'name' => mb_strtolower($m->nama_menu), 'category' => (string) $m->category_id])->values(), JSON_THROW_ON_ERROR) }}"
    data-pos-role="{{ auth()->user()->role }}"
    data-attendance-status="{{ route('attendance.status') }}"
    data-clock-in="{{ route('attendance.clock-in') }}"
    data-clock-out="{{ route('attendance.clock-out') }}"
    data-leave="{{ route('izin.store') }}"
    data-checkout="{{ route('kasir.checkout') }}">
    {{-- Konten POS --}}
    <div class="pos-content">

    <header class="pos-compact-heading">
        <div><h1>Kasir <span> / Pesanan baru</span></h1><p>Pilih menu untuk menambahkan pesanan.</p></div>
        <div class="pos-heading-actions"><span>{{ now()->format('d M Y') }}</span><button type="button" class="soft-button" @click="toggleFullscreen" x-text="fullscreenLabel"></button></div>
    </header>
    <dialog x-ref="presensiDialog" class="presensi-dialog" aria-labelledby="presensi-title" @click="closePresensiBackdrop">
        <header><div><span class="eyebrow">AKTIVITAS KARYAWAN</span><h2 id="presensi-title">Presensi & izin</h2></div><button type="button" autofocus aria-label="Tutup presensi" class="soft-button" @click="closePresensi">Tutup ✕</button></header>

    <div class="rounded-3xl border border-[#D9B08C]/60 bg-white p-5 shadow-sm shadow-[#4B2E1F]/5">
        <div class="flex flex-col gap-5 lg:flex-row lg:items-center lg:justify-between">
            <div class="flex items-start gap-4">
                <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-[#F8F5F0] text-xl text-[#7B4B2A] ring-1 ring-[#D9B08C]/60">
                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="display:inline-block;vertical-align:middle;flex-shrink:0"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                </div>

                <div>
                    <h2 class="text-lg font-black text-[#4B2E1F]">
                        Presensi Hari Ini
                    </h2>

                    <template x-if="shift">
                        <div class="mt-1 text-sm font-semibold text-[#7B4B2A]/75">
                            <span>Shift:</span>
                            <strong class="text-[#4B2E1F]" x-text="shiftStartLabel"></strong>
                            <span>-</span>
                            <strong class="text-[#4B2E1F]" x-text="shiftEndLabel"></strong>
                        </div>
                    </template>

                    <template x-if="noShift">
                        <p class="mt-1 text-sm font-bold text-red-500">
                            Tidak ada jadwal shift hari ini.
                        </p>
                    </template>

                    <template x-if="attendance">
                        <div class="mt-3 flex flex-wrap gap-2 text-xs">
                            <span class="rounded-full bg-emerald-50 px-3 py-1 font-black text-emerald-700">
                                Status: <span x-text="attendanceLabel"></span>
                            </span>

                            <span x-show="clockInTime" class="rounded-full bg-[#F1E5D8] px-3 py-1 font-black text-[#7B4B2A]">
                                Clock In: <span x-text="clockInTime"></span>
                            </span>

                            <span x-show="clockOutTime" class="rounded-full bg-[#FFF3E4] px-3 py-1 font-black text-[#C98A4A]">
                                Clock Out: <span x-text="clockOutTime"></span>
                            </span>
                        </div>
                    </template>
                </div>
            </div>

            <div class="flex flex-wrap gap-2">
                <button @click="clockInFromDialog"
                    :disabled="clockInDisabled"
                    class="rounded-xl bg-emerald-600 px-4 py-2 text-sm font-black text-white shadow-sm transition hover:bg-emerald-700 disabled:cursor-not-allowed disabled:bg-[#E8D8C7] disabled:text-[#7B4B2A]/50">
                    Clock In
                </button>

                <button @click="clockOutFromDialog"
                    :disabled="clockOutDisabled"
                    class="rounded-xl bg-[#C98A4A] px-4 py-2 text-sm font-black text-white shadow-sm transition hover:bg-[#7B4B2A] disabled:cursor-not-allowed disabled:bg-[#E8D8C7] disabled:text-[#7B4B2A]/50">
                    Clock Out
                </button>

                <button @click="leaveFromDialog"
                    :disabled="leaveDisabled"
                    class="rounded-xl bg-[#7B4B2A] px-4 py-2 text-sm font-black text-white shadow-sm transition hover:bg-[#4B2E1F] disabled:cursor-not-allowed disabled:bg-[#E8D8C7] disabled:text-[#7B4B2A]/50">
                    Ajukan Izin
                </button>
            </div>
        </div>
    </div>

    </dialog>
    <a class="mobile-cart-link" href="#order-cart">Pesanan · <span x-text="cartCount"></span> item · <span x-text="totalLabel"></span> ↓</a>
    {{-- POS Layout --}}
    <div class="pos-columns">

        {{-- Kiri: Menu --}}
        <div class="pos-catalog">
            {{-- Search + Category --}}
            <div class="catalog-toolbar rounded-3xl border border-[#D9B08C]/60 bg-white p-5 shadow-sm shadow-[#4B2E1F]/5">
                <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                    <div class="w-full lg:max-w-md">
                        <label for="menu-search" class="mb-2 block text-xs font-black uppercase tracking-wider text-[#7B4B2A]">
                            Cari Menu
                        </label>
                        <input id="menu-search" x-ref="menuSearch" aria-label="Cari menu" type="search" x-model="search" placeholder="Cari espresso, latte, nasi..."
                            class="w-full rounded-2xl border border-[#D9B08C] bg-[#FFFDF9] px-4 py-3 text-sm font-semibold text-black outline-none transition placeholder:text-[#9B8574] focus:border-[#7B4B2A] focus:bg-white focus:ring-4 focus:ring-[#D9B08C]/40">
                    </div>

                    <div class="text-sm font-semibold text-[#7B4B2A]/75">
                        <span class="font-black text-[#4B2E1F]" x-text="filteredMenus.length"></span>
                        menu tersedia
                    </div>
                </div>

                {{-- Tab Kategori --}}
                <div class="category-tabs">
                    <button x-data="jimnyPosCategory" data-category-id="" @click="selectCategory" :aria-pressed="categorySelected"
                        :class="categoryClass"
                        class="rounded-full px-4 py-2 text-xs font-black transition">
                        Semua
                    </button>

                    @foreach($categories as $cat)
                        <button
                            x-data="jimnyPosCategory" data-category-id="{{ $cat->id }}"
                            @click="selectCategory" :aria-pressed="categorySelected" :class="categoryClass"
                            class="rounded-full border px-4 py-2 text-xs font-black transition">
                            {{ $cat->nama_kategori }}
                        </button>
                    @endforeach
                </div>
            </div>

            {{-- Menu Cards --}}
            <div class="product-grid" x-ref="productGrid" :style="catalogStyle">
                @foreach($menus as $menu)
                    @php
                        $categoryName = $menu->category->nama_kategori ?? '';

                        $cardClass = match ($categoryName) {
                            'Milk Base' => 'product-blue',
                            'Non Coffee', 'Tea' => 'product-sage',
                            'Food', 'Snack' => 'product-sand',
                            'Ice Cream' => 'product-lilac',
                            default => 'product-cream',
                        };
                        $accentClass = 'product-badge';
                        $cursor = $menu->stok <= 0 ? 'product-sold-out' : '';
                    @endphp

                    <button type="button" x-data="jimnyPosProduct" data-product-id="{{ $menu->id }}"
                        data-product-name="{{ $menu->nama_menu }}" data-product-price="{{ $menu->harga }}" data-product-stock="{{ $menu->stok }}" class="product-card {{ $cardClass }} {{ $cursor }}"
                        :class="productClass"
                        @disabled($menu->stok <= 0)
                        title="{{ $menu->nama_menu }}{{ $menu->deskripsi ? ' · ' . $menu->deskripsi : '' }}"
                        aria-label="{{ $menu->nama_menu }}, Rp {{ number_format($menu->harga, 0, ',', '.') }}, {{ $menu->stok > 0 ? 'tambahkan ke pesanan' : 'stok habis' }}"
                        x-show="productVisible"
                        @click="addProduct">
                        <div class="product-photo">
                            <x-menu-photo :menu="$menu" />
                        </div>
                        <span class="product-name">{{ $menu->nama_menu }}</span>
                        <div class="product-info-row">
                            <span class="product-category">{{ $categoryName ?: 'Menu' }}</span>
                            <span class="product-stock {{ $menu->stok <= $menu->minimum_stok ? 'is-low' : '' }}">{{ $menu->stok > 0 ? 'Stok: '.$menu->stok : 'Stok: 0 · Habis' }}</span>
                        </div>
                        <span class="product-bottom"><strong>Rp {{ number_format($menu->harga, 0, ',', '.') }}</strong><span class="product-plus" aria-hidden="true" x-text="productPlus">+</span></span>
                    </button>
                @endforeach
            </div>
            <div class="empty-state panel" x-show="noVisibleMenus" x-cloak>
                <strong>Menu tidak ditemukan</strong><p>Coba kata kunci lain atau pilih semua kategori.</p>
                <button class="soft-button" @click="resetSearch">Reset pencarian</button>
            </div>
            <div class="catalog-pager" aria-label="Halaman menu">
                <span aria-live="polite" x-text="pageSummary"></span>
                <div x-show="hasPages" x-cloak><button type="button" @click="previousPage" :disabled="firstPage" aria-label="Halaman menu sebelumnya">←</button><span x-text="pageLabel"></span><button type="button" @click="nextPage" :disabled="lastPage" aria-label="Halaman menu berikutnya">→</button></div>
            </div>
        </div>

        {{-- Kanan: Cart --}}
        <div id="order-cart" class="order-cart rounded-3xl border border-[#D9B08C]/60 bg-white shadow-sm shadow-[#4B2E1F]/5 xl:sticky xl:top-24 xl:h-fit">
            <div class="border-b border-[#E8D8C7] bg-gradient-to-br from-white to-[#F8F5F0] px-5 py-4">
                <div class="flex items-center justify-between">
                    <div>
                        <h2 class="text-lg font-black text-[#4B2E1F]">
                            Pesanan
                        </h2>
                        <p class="text-xs font-semibold text-[#7B4B2A]/75">
                            <span x-text="cartCount"></span> item ·
                            <span x-text="totalLabel"></span>
                        </p>
                    </div>

                    <div class="flex h-11 w-11 items-center justify-center rounded-2xl bg-[#F8F5F0] text-xl text-[#7B4B2A] ring-1 ring-[#D9B08C]/60">
                        <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="display:inline-block;vertical-align:middle;flex-shrink:0"><path d="M3 3h2l3 12h11l2-8H6M9 20h.01M18 20h.01"/></svg>
                    </div>
                </div>
            </div>

            <div class="cart-body p-5">
                {{-- Nama Pelanggan --}}
                <div class="mb-4">
                    <label class="mb-2 block text-xs font-black uppercase tracking-wider text-[#7B4B2A]">
                        Nama Pelanggan <span class="text-red-500">*</span>
                    </label>

                    <input type="text" x-ref="customerNameInput" x-model="namaPelanggan" placeholder="Masukkan nama pelanggan..."
                        autocomplete="off" @keydown.enter.prevent="focusMenuSearch"
                        class="w-full rounded-2xl border border-[#D9B08C] bg-[#FFFDF9] px-4 py-3 text-sm font-semibold text-black outline-none transition placeholder:text-[#9B8574] focus:border-[#7B4B2A] focus:bg-white focus:ring-4 focus:ring-[#D9B08C]/40">
                </div>

                {{-- Cart Items --}}
                <div class="cart-items mb-4 space-y-2 overflow-y-auto pr-1">
                    <template x-if="cartEmpty">
                        <div class="rounded-2xl border border-dashed border-[#D9B08C] bg-[#FFFDF9] p-8 text-center">
                            <p class="text-sm font-bold text-[#7B4B2A]/70">
                                Belum ada pesanan
                            </p>
                            <p class="mt-1 text-xs font-semibold text-[#7B4B2A]/60">
                                Klik menu untuk menambahkan item.
                            </p>
                        </div>
                    </template>

                    <template x-for="item in cart" :key="item.id">
                        <div class="cart-line rounded-2xl border border-[#E8D8C7] bg-[#FFFDF9] p-3" x-data="jimnyPosCartRow" :class="rowClass">
                            <div class="mb-3 flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-black text-[#4B2E1F]" x-text="item.nama"></p>
                                    <p class="text-xs font-black text-[#7B4B2A]" x-text="itemPriceLabel"></p>
                                </div>

                                <button @click="removeCartItem" class="rounded-lg px-2 py-1 text-xs font-black text-red-500 transition hover:bg-red-50 hover:text-red-700">
                                    ✕
                                </button>
                            </div>

                            <div class="flex items-center justify-between">
                                <div class="flex items-center gap-2">
                                    <button :aria-label="decreaseLabel" @click="decreaseCartItem" class="flex h-8 w-8 items-center justify-center rounded-xl bg-white text-sm font-black text-[#7B4B2A] shadow-sm ring-1 ring-[#D9B08C]/60 transition hover:bg-[#F8F5F0]">
                                        -
                                    </button>

                                    <span class="w-7 text-center text-sm font-black text-[#4B2E1F]" x-text="item.qty"></span>

                                    <button :aria-label="increaseLabel" @click="increaseCartItem" :disabled="increaseDisabled" :title="increaseTitle" class="flex h-8 w-8 items-center justify-center rounded-xl bg-[#7B4B2A] text-sm font-black text-white shadow-sm transition hover:bg-[#4B2E1F] disabled:cursor-not-allowed disabled:opacity-50">
                                        +
                                    </button>
                                </div>

                                <p class="text-sm font-black text-[#4B2E1F]" x-text="itemTotalLabel"></p>
                            </div>
                        </div>
                    </template>
                </div>

                {{-- Total --}}
                <div data-motion-total class="cart-totals mb-4 rounded-2xl border border-[#D9B08C]/70 bg-[#FFFDF9] p-4">
                    <div class="space-y-2">
                        <div class="flex justify-between text-sm font-semibold text-[#7B4B2A]/75">
                            <span>Subtotal</span>
                            <span class="font-black text-[#4B2E1F]" x-text="subtotalLabel"></span>
                        </div>

                        <div class="flex justify-between text-sm font-semibold text-[#7B4B2A]/75">
                            <span>Pajak (3%)</span>
                            <span class="font-black text-[#4B2E1F]" x-text="taxLabel"></span>
                        </div>

                        <div class="border-t border-[#E8D8C7] pt-3">
                            <div class="flex items-end justify-between">
                                <span class="text-sm font-black text-[#4B2E1F]">Total</span>
                                <span class="text-2xl font-black text-[#7B4B2A]" x-text="totalLabel"></span>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Status presensi dan tombol bayar --}}
                <div x-show="attendanceCheckoutBlocked" x-cloak
                    class="mb-3 rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs font-semibold text-amber-900"
                    role="status" aria-live="polite">
                    <p x-text="attendanceCheckoutMessage"></p>
                    <div class="mt-2 flex flex-wrap gap-2">
                        <button type="button" @click="openPresensi"
                            class="rounded-lg border border-amber-300 px-3 py-2 font-bold">Buka Presensi</button>
                        <button type="button" @click="loadAttendanceStatus" :disabled="attendanceRefreshDisabled"
                            class="rounded-lg border border-amber-300 px-3 py-2 font-bold disabled:opacity-50">Periksa Ulang</button>
                    </div>
                </div>
                {{-- Tombol Bayar --}}
                <div class="grid grid-cols-2 gap-3">
                    <button type="button" @click="checkoutCash" :disabled="checkoutDisabled" disabled
                        class="rounded-2xl bg-emerald-600 py-3 text-sm font-black text-white shadow-sm transition hover:bg-emerald-700 disabled:cursor-not-allowed disabled:bg-[#E8D8C7] disabled:text-[#7B4B2A]/50">
                        Cash
                    </button>

                    <button type="button" @click="checkoutQris" :disabled="checkoutDisabled" disabled
                        class="rounded-2xl bg-[#7B4B2A] py-3 text-sm font-black text-white shadow-sm transition hover:bg-[#4B2E1F] disabled:cursor-not-allowed disabled:bg-[#E8D8C7] disabled:text-[#7B4B2A]/50">
                        QRIS
                    </button>
                </div>

                <button @click="konfirmasiHapusSemuaPesanan" x-show="cartHasItems"
                    class="mt-3 w-full rounded-2xl border border-red-200 bg-red-50 py-2 text-xs font-black text-red-600 transition hover:bg-red-100">
                    Hapus Semua Pesanan
                </button>
            </div>
        </div>
    </div>
    </div>
    <div class="pos-toast" role="status" aria-live="polite" x-show="notice" x-cloak x-text="notice"></div>
</div>
@endsection
