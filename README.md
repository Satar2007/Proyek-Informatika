## Install on your own machine / self-host

> Distribution candidate: use a new empty database, not the developer database.
> No production hosting is provided. Review [release gates](docs/distribution/RELEASE-GATE.md).

- [Windows/Linux and Docker installation](docs/distribution/INSTALLATION.md)
- [Custom branding, Midtrans and Ollama](docs/distribution/CONFIGURATION.md)
- [Self-hosted deployment and troubleshooting](docs/distribution/DEPLOYMENT.md)

<div align="center">
  <img src="docs/assets/jimny-coffee-brown-hero.gif" alt="JIMNY COFFEE" width="100%" />

  <img src="https://readme-typing-svg.demolab.com?font=Fira+Code&weight=600&size=25&duration=3000&pause=1000&color=BC783F&center=true&vCenter=true&width=500&lines=Smart+Point+of+Sale;Coffee+Shop+Management" alt="Smart Point of Sale" />

  <p><strong>Final Engineering Superset · <a href="https://github.com/Satar2007/Proyek-Informatika/releases/tag/v3.0.0-final-superset">v3.0.0</a></strong></p>
  <p>Inventory · Payments · Business Intelligence · Local AI</p>

  <img src="https://img.shields.io/badge/Laravel-13.44.1-EF4444?style=flat-square" alt="Laravel 13.44.1" />
  <img src="https://img.shields.io/badge/PHP-8.4.1%2B-777BB4?style=flat-square" alt="PHP 8.4.1+ (locked dependencies)" />
  <img src="https://img.shields.io/badge/MySQL-8-4479A1?style=flat-square" alt="MySQL 8" />
  <img src="https://img.shields.io/badge/Frontend-Blade%20%26%20Vite-BC783F?style=flat-square" alt="Blade and Vite" />
  <img src="https://img.shields.io/badge/AI-Ollama%20%2F%20Qwen3-444444?style=flat-square" alt="Ollama and Qwen3" />
  <img src="https://img.shields.io/badge/Payments-Midtrans%20Sandbox-3158A4?style=flat-square" alt="Midtrans Sandbox" />

  <p><a href="#fitur-utama">Fitur</a> · <a href="#arsitektur-sistem">Arsitektur</a> · <a href="#jimny-smart-assistant">AI</a> · <a href="#keamanan-aplikasi">Keamanan</a> · <a href="#preview-aplikasi">Preview</a> · <a href="#quick-start">Instalasi</a> · <a href="#pengujian-dan-validasi">Pengujian</a> · <a href="#dokumentasi">Dokumentasi</a></p>
</div>

## Ringkasan proyek

**JIMNY Coffee** adalah aplikasi web untuk mengelola operasional kedai kopi dalam satu sistem: pemesanan, transaksi tunai dan QRIS, inventaris, pengelolaan karyawan, laporan bisnis, serta asisten AI lokal. Proyek ini dikembangkan secara kolaboratif oleh mahasiswa Informatika Universitas Sanata Dharma sebagai proyek akademik dan portofolio rekayasa perangkat lunak.

> **Release:** [v3.0.0 — 8 Desember 2026](https://github.com/Satar2007/Proyek-Informatika/releases/tag/v3.0.0-final-superset) · [PR #58](https://github.com/Satar2007/Proyek-Informatika/pull/58) · CI 2/2 lulus. Baseline source aplikasi: [`6fecf7f`](https://github.com/Satar2007/Proyek-Informatika/commit/6fecf7fccf5085b6f8b41333cbcd602941786089) (PR #57); rilis dokumentasi tidak mengubah kode aplikasi. [GitHub Pages](https://satar2007.github.io/Proyek-Informatika/) menyediakan situs dokumentasi, bukan deployment Laravel.

## Fitur utama

| Modul | Kemampuan |
| :-- | :-- |
| **Point of Sale** | Pencarian menu, keranjang, checkout, pembayaran Cash/QRIS Sandbox, struk, riwayat transaksi. |
| **Inventory** | Pengelolaan menu dan kategori, harga, penyesuaian stok, reservasi dan log stok. |
| **Business Analytics** | Dashboard, laporan harian/bulanan, ekspor laporan, tren, perbandingan periode, menu terlaris, proyeksi kebutuhan. |
| **Workforce Management** | Shift, clock-in/clock-out, pengajuan izin, persetujuan izin, rekap kehadiran. |
| **Account Management** | Autentikasi, akun berbasis peran, pembatasan akses dan audit perubahan role. |
| **JIMNY Smart Assistant (JSA)** | Fakta POS terverifikasi, kalkulasi bisnis, rekomendasi berbasis aturan, forecasting, chatbot lokal opsional. |
| **Application Security** | Validasi input, kontrol akses, integritas pembayaran, checkout idempotency, mitigasi SQL injection/XSS, rate limiting dan security logging. |

### Hak akses pengguna

| Peran | Fokus utama |
| :-- | :-- |
| **Owner** | Dashboard Owner, analitik bisnis, laporan dan transaksi sesuai otorisasi, rekap kehadiran; tidak mengoperasikan POS atau dashboard Admin. |
| **Admin** | Dashboard Admin, POS, menu dan stok, shift, izin, manajemen akun dan audit role. |
| **Kasir** | POS, pembayaran, transaksi sesuai otorisasi, absensi, izin, dan analitik operasional sesuai cakupan akun. |

Registrasi publik dinonaktifkan. Hak akses tidak hanya ditentukan oleh tampilan antarmuka, tetapi diperiksa melalui middleware dan controller di backend.

## Arsitektur sistem

```mermaid
flowchart TD
    U[Owner / Admin / Kasir] --> UI[Blade + Tailwind CSS + JavaScript]
    UI --> AUTH[Laravel routes + auth + role middleware]
    AUTH --> POS[POS / Payment / Stock]
    AUTH --> OPS[Menu / Account / Attendance]
    AUTH --> BI[Reporting / Analytics]
    AUTH --> JSA[Smart Assistant controllers]
    POS --> DB[(MySQL)]
    OPS --> DB
    BI --> DB
    POS --> MT[Midtrans Sandbox]
    MT --> WH[Verified payment notification]
    WH --> POS
    JSA --> FACT[Deterministic facts / calculation / context guards]
    FACT --> DB
    JSA --> AI[Ollama local inference]
    JSA --> FALL[POS fallback]
    DB -. approved aggregate export .-> ML[Python learning / evaluation pipeline]
    ML -. reviewed candidate artifacts .-> AI
```

Diagram konseptual integrasi sistem. Detail komponen dan alur tersedia dalam [arsitektur sistem](jimny-coffee/docs/ARCHITECTURE.md).

## JIMNY Smart Assistant

JSA menggabungkan analitik deterministik, sistem pendukung keputusan dan model bahasa lokal. Angka bisnis tetap bersumber dari query dan kalkulasi aplikasi, bukan dari tebakan LLM.

| Lapisan | Implementasi |
| :-- | :-- |
| **Live POS facts** | `JsaLiveFactResponder`: stok menu aktif, penerimaan hari ini, dan tiga menu terlaris selama tujuh hari terakhir untuk intent yang didukung. |
| **Business calculation** | `JsaBusinessCalculator`, `JsaExplicitChangeResponder`, `JsaVerifiedPeriodComparison`. |
| **Analytics & decisions** | `JsaAnalyticsService`, `JsaDecisionService`, `JimnyOwnerV20Service`. |
| **Context & answer integrity** | `JsaConversationContext`, `JsaInferenceGuard`, `JsaAnswerValidator`. |
| **Local inference** | `JimnyLocalAiController` dan `JimnyOwnerV20Controller` menggunakan Ollama pada `127.0.0.1:11434`, dengan alias model `jimny-qwen3:adaptive`. |
| **Offline engineering** | Script pengelolaan dataset, forecasting, Random Forest eksperimental, LoRA/QLoRA, semantic gate, promotion gate dan unified learning. |

Dokumentasi lengkap: [JSA & AI Engineering](jimny-coffee/docs/SMART-ASSISTANT.md), termasuk alur inference, lifecycle model, evaluasi, dan batasan learning.

### Contoh pertanyaan

| Pertanyaan | Sumber jawaban untuk intent yang cocok |
| :-- | :-- |
| `stok tubruk` | Stok menu aktif dengan pencocokan nama dari POS. |
| `penerimaan harian` | Transaksi sukses dan lunas hari ini; penerimaan menggunakan `grand_total`, penjualan sebelum pajak menggunakan `total - diskon`. |
| `3 menu terlaris 7 hari terakhir` | Agregasi jumlah porsi transaksi sukses dan lunas dalam jendela tujuh hari. |

Untuk Kasir, agregasi transaksi dibatasi pada akun sendiri; Owner/Admin dapat mengakses cakupan bisnis sesuai otorisasi. Jika data gagal dibaca, respons tidak menganggap nilai yang belum diketahui sebagai nol. Tidak semua pertanyaan bebas memperoleh label terverifikasi.

### Forecasting dan pengelolaan model

JSA mendukung forecasting statistik (Moving Average dan Weekday Blend), eksperimen Random Forest, serta pipeline evaluasi dan fine-tuning kandidat. Pembaruan konteks offline berbeda dari pelatihan bobot model; kandidat memerlukan evaluasi sebelum promosi. Bobot hasil pengembangan tidak didistribusikan melalui GitHub Clone. Detail metode, model, dan quality gate tersedia di [JSA & AI Engineering](jimny-coffee/docs/SMART-ASSISTANT.md).

## Keamanan aplikasi

| Area | Perlindungan yang dikembangkan |
| :-- | :-- |
| Authentication & authorization | Role middleware, pemeriksaan akses objek, pembatasan registrasi publik, rate limiting dan audit role. |
| SQL injection & XSS | Parameter binding pada query terkait, escaping output dan pengamanan rendering POS/stream AI. |
| Payment integrity | Validasi status dan signature, secret notifikasi terpisah, lock bersama, pencegahan pembayaran duplikat dan penanganan pembatalan Snap. |
| Checkout & inventory | Idempotency, transaksi database, reservasi stok dan penanganan concurrency/deadlock. |
| Session & HTTP headers | CSRF, konfigurasi session, nosniff, frame restrictions, referrer/permissions policy, CSP report-only atau opt-in enforcement. |
| Operational safety | Pemisahan database pengujian, pembatasan seeder, security event logging dan panduan recovery. |
| AI security | Pembatasan role, isolasi konteks/simulasi dan validasi fakta bisnis. |

CSP default masih report-only. Enforcement telah diuji pada halaman staging tertentu; penerimaan deployment HTTPS/LAN dan produksi belum selesai.

[Application Security](jimny-coffee/docs/APPLICATION-SECURITY.md) · [Security Policy](SECURITY.md).

## Technology stack

| Area | Teknologi |
| :-- | :-- |
| Backend | PHP, Laravel **13.44.1** (lockfile), Eloquent, Breeze scaffolding |
| Database | MySQL; MySQL 8.0.30 tercatat pada audit lokal terdahulu |
| Frontend | Blade, Tailwind CSS **3.4.19**, Alpine CSP **3.15.12**, SweetAlert2 **11.26.26** |
| Build | Composer, npm, Vite **8.3.8** |
| Payment | Midtrans PHP SDK (`^2.6`), QRIS Sandbox |
| AI & ML | Python, Ollama, Qwen3, pipeline evaluasi/learning |
| QA | PHPUnit **12.5.26**, Node.js tests, Python unittest, Playwright pada staging terpisah |
| Collaboration | Git, GitHub, pull requests, GitHub Actions |

Versi bernomor penuh di atas berasal dari lockfile. Rentang versi adalah constraint, bukan versi runtime yang terdeteksi di setiap perangkat.

## Preview aplikasi

<table>
  <tr><th>Kasir / Point of Sale</th><th>Owner / Business Dashboard</th></tr>
  <tr><td><img src="docs/screenshots/02-kasir-pos.webp" alt="Preview historis POS" width="100%" /></td><td><img src="docs/screenshots/06-owner-dashboard.webp" alt="Preview historis Owner" width="100%" /></td></tr>
  <tr><th>Admin Dashboard</th><th>Menu &amp; Inventory</th></tr>
  <tr><td><img src="docs/screenshots/11-admin-dashboard.webp" alt="Preview historis Admin" width="100%" /></td><td><img src="docs/screenshots/13-admin-kelola-menu.webp" alt="Preview historis pengelolaan menu" width="100%" /></td></tr>
</table>

> **Preview historis — September 2026.** Gambar ini mempertahankan dokumentasi antarmuka yang telah tersedia sebelumnya. Angka pada gambar bukan data operasional terkini; tampilan dapat berbeda dari baseline aplikasi saat ini.

[Indeks preview dan panduan screenshot](docs/screenshots/README.md)

## Quick Start

Gunakan [panduan instalasi distribusi](docs/distribution/INSTALLATION.md) dari clone baru. Native memerlukan Python 3.11+, PHP 8.5, Composer 2, Node 22.12+, MySQL 8 dan database baru kosong dengan user khusus. Docker memerlukan Docker Engine/Desktop, Compose v2 dan Python 3.11+.

```powershell
git clone https://github.com/Satar2007/Proyek-Informatika.git
cd Proyek-Informatika\jimny-coffee
powershell -NoProfile -ExecutionPolicy Bypass -File scripts/distribution/install-windows.ps1
```

Linux: `bash scripts/distribution/install-linux.sh`. Docker: `python3 scripts/distribution/setup.py docker` (Windows: `python`). Installer membuat environment baru; jangan membuat `.env` manual terlebih dahulu atau menjalankan installer pada database lama. Setelah instalasi native, jalankan `php artisan serve --host=127.0.0.1 --port=8000`. Docker default tersedia di `http://127.0.0.1:8080`.

Lihat [konfigurasi branding dan AI](docs/distribution/CONFIGURATION.md) serta [panduan hosting sendiri](docs/distribution/DEPLOYMENT.md). Fresh install tetap harus dibuktikan melalui release gate; tidak ada server produksi yang disediakan.

## Pengujian dan validasi

| Bukti pengujian | Hasil yang dilaporkan | Lingkup |
| :-- | :-- | :-- |
| R8 regression | 551/551 PASS (275 Laravel, 70 JS, 206 Python) | Baseline R8, sebelum PR #56–#57; bukan hasil full-suite ulang pada HEAD terbaru. |
| PR #56 targeted regression | 126/126 PASS | 37 PHP, 72 JS, 17 Python; perbaikan live facts dan UI. |
| PR #57 targeted regression | 2 PASS, 30 assertions | Pertanyaan POS singkat; dilengkapi verifikasi browser lokal Kasir. |
| R10 guest browser | 11/11 PASS | Login guest, akses terlarang, viewport mobile. |
| R10 authenticated staging | 37 PASS, 0 FAIL, 4 SKIP | Pemeriksaan role, HTTP, CSP, JavaScript dan aset lokal pada source PR #57; exit 0. |
| R11 bounded GET | 5/10 worker PASS; 25 worker melampaui batas p95 uji 2,5 detik | PHP development server, bukan benchmark kapasitas produksi. |

Hasil historis di atas tidak dijumlahkan karena cakupannya dapat tumpang tindih. Pada PR #58, kedua job CI (Laravel dan Python ML) lulus. Status pemeriksaan terbaru tersedia di [GitHub Actions](https://github.com/Satar2007/Proyek-Informatika/actions).

[Testing & Quality Assurance](jimny-coffee/docs/TESTING.md) menjelaskan reproduksi, cakupan, dan batasan. Clean-clone acceptance, HTTPS/LAN, mutating E2E lengkap, beban produksi representatif, dan penerimaan kandidat AI belum terverifikasi sepenuhnya.

## Struktur repository

```text
Proyek-Informatika/
├── .github/workflows/          # Continuous integration
├── docs/                       # Visual, panduan, dan arsip proyek
├── jimny-coffee/
│   ├── app/                    # Controllers, models, services, middleware
│   ├── bootstrap/ & config/     # Bootstrap dan konfigurasi
│   ├── database/               # Migration, factories, seeders
│   ├── public/ & resources/    # Aset UI dan Blade/JavaScript
│   ├── routes/                 # Web, auth, console routes
│   ├── scripts/                # AI/ML, learning, evaluasi, monitoring
│   ├── tests/                  # Unit, feature, JS dan regression
│   └── docs/                   # Dokumen teknis pengembangan
└── README.md
```

Dependensi, konfigurasi lokal, data operasional, dan bobot AI privat tidak disertakan dalam clone; panduan instalasi menjelaskan cara menyiapkan lingkungan baru.

## Dokumentasi

Panduan instalasi dan dokumentasi teknis:

| Topik | Dokumen |
| :-- | :-- |
| Preview aplikasi | [Visual documentation](docs/screenshots/README.md) |
| Instalasi dari GitHub | [Installation guide](jimny-coffee/docs/INSTALLATION.md) · [README aplikasi](jimny-coffee/README.md) |
| Arsitektur dan ERD | [System architecture](jimny-coffee/docs/ARCHITECTURE.md) · [Database & ERD](jimny-coffee/docs/DATABASE.md) |
| Testing & QA | [Test inventory, CI, and validation](jimny-coffee/docs/TESTING.md) |
| Deploy lokal | [Deployment readiness](jimny-coffee/docs/deployment-readiness.md) |
| CSP | [CSP enforcement readiness](jimny-coffee/docs/csp-enforcement-readiness.md) |
| Security | [Application Security](jimny-coffee/docs/APPLICATION-SECURITY.md) · [Security policy](SECURITY.md) · [Security patch R3](jimny-coffee/docs/JIMNY-SECURITY-PATCH-R3.md) · [Security logging](jimny-coffee/docs/security-logging.md) |
| Backup & recovery | [Disaster recovery](jimny-coffee/docs/disaster-recovery.md) |
| AI learning | [AutoLearning Fase 3](jimny-coffee/docs/JSA-Qwen3-AutoLearning-Fase3.md) · [Balanced Training](jimny-coffee/docs/JSA-Balanced-Training-Fase6.md) |
| AI validation | [Explicit calculator](jimny-coffee/docs/JSA-Fase8-Explicit-Calculator.md) · [Quality Gate V3](jimny-coffee/docs/JSA-Quality-Gate-V3.md) · [Review Gate](jimny-coffee/docs/JSA-Fase9C-Review-Gate.md) |
| Release | [Changelog](CHANGELOG.md) · [Official release](https://github.com/Satar2007/Proyek-Informatika/releases/tag/v3.0.0-final-superset) |
| Kontribusi | [Contribution guide](CONTRIBUTING.md) · [GitHub Pages source](docs/index.html) |
| Kontribusi historis | [Bukti Week 1](docs/progress/week-01/) |
| Panduan lama | [README lengkap sebelumnya](docs/guides/README-LENGKAP.md) · [Arsip legacy](docs/legacy/) |

Dokumentasi fase lama merupakan arsip pengembangan. Gunakan panduan instalasi terbaru untuk lingkungan baru.

## Riwayat pengembangan

| Milestone | Perubahan |
| :-- | :-- |
| `v2.0-superset-final` | Tag historis 30 September 2026, commit `df6c96c`. |
| [PR #42](https://github.com/Satar2007/Proyek-Informatika/pull/42) | Payment, stock, account audit dan JSA. |
| [PR #43](https://github.com/Satar2007/Proyek-Informatika/pull/43) | SQL injection hardening. |
| [PR #55](https://github.com/Satar2007/Proyek-Informatika/pull/55) | R8 local release candidate. |
| [PR #56](https://github.com/Satar2007/Proyek-Informatika/pull/56) | Verifikasi fakta POS, konsolidasi AI dan perlindungan offline learning. |
| [PR #57](https://github.com/Satar2007/Proyek-Informatika/pull/57) | Dukungan pertanyaan live POS singkat. |
| [v3.0.0 — Final Engineering Superset](https://github.com/Satar2007/Proyek-Informatika/releases/tag/v3.0.0-final-superset) | Release source publik dan dokumentasi engineering; PR #58, 8 Desember 2026. |


## Kontributor tim

Proyek kolaborasi Informatika — Universitas Sanata Dharma.

| Anggota | Kontribusi utama |
| :-- | :-- |
| [Rafael Paskah Bintang Pinasthi](https://github.com/Satar2007) | Integrasi proyek, pembayaran, stok, AI integration, testing dan CI. |
| [Dion](https://github.com/dion1727) | Point of Sale dan kasir. |
| [Andika (Dika)](https://github.com/Tayzarrr) | Laporan penjualan dan JSA Intelligence. |
| Afrino Alka Daraya | Shift, absensi dan pengajuan izin. |
| Valentinus | Autentikasi, manajemen akun dan dokumentasi. |

[Riwayat kontribusi](docs/progress/) · [Contributing](CONTRIBUTING.md).
