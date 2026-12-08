<div align="center">
  <img src="docs/assets/jimny-coffee-brown-hero.gif" alt="JIMNY COFFEE" width="100%" />

  <img src="https://readme-typing-svg.demolab.com?font=Fira+Code&weight=600&size=25&duration=3000&pause=1000&color=BC783F&center=true&vCenter=true&width=500&lines=Smart+Point+of+Sale;Coffee+Shop+Management" alt="Smart Point of Sale" />

  <h1>JIMNY Coffee — Final Engineering Superset</h1>
  <p><strong>Intelligent Point of Sale &amp; Coffee Shop Management System</strong></p>
  <p>Point of Sale · Inventory · Secure Payments · Business Intelligence · Local AI</p>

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

> **Baseline aplikasi:** [`6fecf7f`](https://github.com/Satar2007/Proyek-Informatika/commit/6fecf7fccf5085b6f8b41333cbcd602941786089), merge [PR #57](https://github.com/Satar2007/Proyek-Informatika/pull/57), 6 Desember 2026. Status: kandidat aplikasi lokal teruji pada lingkup yang dicatat; belum merupakan penerimaan deployment produksi. Dokumentasi ini menggunakan snapshot source 8 Desember 2026. Nama edisi Final Engineering Superset adalah identitas dokumentasi, bukan tag release baru yang telah diterbitkan.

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

Diagram menunjukkan integrasi konseptual, bukan urutan pemanggilan method atau jaminan semua jalur dijalankan. Source Laravel berada dalam [`jimny-coffee/`](jimny-coffee/); proses learning dan eksperimen AI berada dalam [`jimny-coffee/scripts/`](jimny-coffee/scripts/).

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

- Owner V20 membandingkan Moving Average 28 hari dan Weekday Blend, dengan evaluasi historis dan holdout. Saran restok merupakan estimasi porsi menu, bukan instruksi pembelian atau perubahan stok otomatis.
- Model utama pada runtime lokal tim adalah `jimny-qwen3:adaptive`. Tag Small, Security Candidate dan Rollback merupakan bagian eksperimen pengembangan; kandidat bukan otomatis model produksi. Bobot model hasil pengembangan tidak tersedia melalui GitHub Clone.
- Pipeline learning mendukung snapshot data dan pembaruan konteks offline. Mode `Run-JsaUnified.ps1 -DailyOnly` tidak menjalankan QLoRA bulanan. Keberhasilan pembaruan konteks tidak membuktikan perubahan bobot atau peningkatan kualitas inference.
- Dataset pengembangan dapat mencakup data sintetis. Hasil benchmark atau forecasting pada data tersebut tidak menjamin akurasi bisnis nyata. Lihat [Quality Gate V3](jimny-coffee/docs/JSA-Quality-Gate-V3.md) dan [Semantic Gate](jimny-coffee/docs/JSA-Semantic-Gate-Fase5.md) untuk dokumentasi fase evaluasi.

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

CSP enforcement sudah diuji pada halaman tertentu di staging HTTP, tetapi konfigurasi default source masih report-only. TLS, secure cookies pada deployment HTTPS, HSTS, kompatibilitas QRIS pihak ketiga dan penerimaan produksi tetap memerlukan validasi. Tidak ada klaim bahwa aplikasi bebas kerentanan.

Panduan lengkap: [Application Security](jimny-coffee/docs/APPLICATION-SECURITY.md) · [Kebijakan pelaporan kerentanan](SECURITY.md).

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

Panduan ini khusus **instalasi baru dari GitHub Clone**, menggunakan database lokal kosong dan konfigurasi milik pengguna. Gunakan PHP 8.5, Composer 2, Node.js 22.12+ (seri 22), MySQL 8 dan Git. PHP minimal berdasarkan lockfile adalah 8.4.1; tetap jalankan `composer check-platform-reqs`.

```powershell
git clone -b main https://github.com/Satar2007/Proyek-Informatika.git
cd Proyek-Informatika\jimny-coffee
if (-not (Test-Path '.env')) { Copy-Item '.env.example' '.env' }
composer install
composer check-platform-reqs
npm ci
npm run build
```

Setelah itu, ikuti [panduan instalasi lengkap](jimny-coffee/docs/INSTALLATION.md) untuk membuat database baru, mengatur `.env`, membuat APP_KEY pada instalasi baru, menjalankan migration, dan menyiapkan akun lokal melalui seeder opt-in. Jangan menjalankan migration atau seeder pada database yang sudah berisi data tanpa peninjauan dan backup.

Setelah konfigurasi dan inisialisasi database selesai:

```powershell
php artisan serve --host=127.0.0.1 --port=8000
```

Buka <http://127.0.0.1:8000>. AI generatif lokal dan Midtrans Sandbox bersifat opsional; panduan lengkap menjelaskan keduanya, termasuk perbedaan model dasar dan model hasil pengembangan. Source publik tidak menyertakan kredensial, data operasional, atau bobot model hasil pengembangan.

## Pengujian dan validasi

| Bukti pengujian | Hasil yang dilaporkan | Lingkup |
| :-- | :-- | :-- |
| R8 regression | 551/551 PASS (275 Laravel, 70 JS, 206 Python) | Baseline R8, sebelum PR #56–#57; bukan hasil full-suite ulang pada HEAD terbaru. |
| PR #56 targeted regression | 126/126 PASS | 37 PHP, 72 JS, 17 Python; perbaikan live facts dan UI. |
| PR #57 targeted regression | 2 PASS, 30 assertions | Pertanyaan POS singkat; dilengkapi verifikasi browser lokal Kasir. |
| R10 guest browser | 11/11 PASS | Login guest, akses terlarang, viewport mobile. |
| R10 authenticated staging | 37 PASS, 0 FAIL, 4 SKIP | Pemeriksaan role, HTTP, CSP, JavaScript dan aset lokal pada source PR #57; exit 0. |
| R11 bounded GET | 5/10 worker PASS; 25 worker melampaui batas p95 uji 2,5 detik | PHP development server, bukan benchmark kapasitas produksi. |

Angka di atas berasal dari log pengujian lokal tim 6 Desember 2026; laporan lengkap privat tidak disertakan dalam Git. Suite tidak dijumlahkan karena lingkup dapat tumpang tindih. Pengujian R10 tidak mencakup mutasi checkout/absensi, seluruh aset pihak ketiga, atau HTTPS LAN. R9–R15 belum seluruhnya selesai. CI pada setiap commit perlu diperiksa di [GitHub Actions](https://github.com/Satar2007/Proyek-Informatika/actions).

Panduan reproduksi, cakupan CI, hasil historis dan batasan pengujian: [Testing & Quality Assurance](jimny-coffee/docs/TESTING.md). Gunakan clone dan database testing terisolasi; suite PHP dapat mengubah skema dan data.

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

`vendor/`, `node_modules/`, `public/build/`, `.env`, bobot Ollama dan aset runtime JSA privat tidak otomatis tersedia dari clone. Jangan commit data transaksi, hash password, konfigurasi mesin, backup, atau credential ke repository publik.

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
| Release | [Changelog](CHANGELOG.md) · [Draft release notes](docs/RELEASE-NOTES-v3.0.0.md) |
| Kontribusi | [Contribution guide](CONTRIBUTING.md) · [GitHub Pages source](docs/index.html) |
| Kontribusi historis | [Bukti Week 1](docs/progress/week-01/) |
| Panduan lama | [README lengkap sebelumnya](docs/guides/README-LENGKAP.md) · [Arsip legacy](docs/legacy/) |

Dokumen lama dipertahankan sebagai catatan fase pengembangan; versi, status atau perintah lama tidak otomatis berlaku untuk baseline sekarang. Dokumentasi historis bukan pengganti panduan instalasi untuk baseline ini.

## Riwayat pengembangan

| Milestone | Perubahan |
| :-- | :-- |
| `v2.0-superset-final` | Tag historis 30 September 2026, commit `df6c96c`. |
| [PR #42](https://github.com/Satar2007/Proyek-Informatika/pull/42) | Payment, stock, account audit dan JSA. |
| [PR #43](https://github.com/Satar2007/Proyek-Informatika/pull/43) | SQL injection hardening. |
| [PR #55](https://github.com/Satar2007/Proyek-Informatika/pull/55) | R8 local release candidate. |
| [PR #56](https://github.com/Satar2007/Proyek-Informatika/pull/56) | Verifikasi fakta POS, konsolidasi AI dan perlindungan offline learning. |
| [PR #57](https://github.com/Satar2007/Proyek-Informatika/pull/57) | Dukungan pertanyaan live POS singkat. |

Kandidat tag berikutnya adalah `v3.0.0-final-superset`, belum diterbitkan. Lihat [changelog](CHANGELOG.md) dan [draft release notes](docs/RELEASE-NOTES-v3.0.0.md). Publikasi menunggu validasi dokumentasi dan review tim; tag historis tidak diganti. GitHub Pages adalah situs statis dokumentasi, bukan bukti bahwa Laravel/MySQL sudah di-host secara online.

## Kontributor tim

Proyek kolaborasi Informatika — Universitas Sanata Dharma. Pembagian berikut mengikuti dokumentasi tim sebelumnya; bukti pekerjaan per anggota dapat dilihat pada [arsip progress](docs/progress/).

| Anggota | Kontribusi utama |
| :-- | :-- |
| [Rafael Paskah Bintang Pinasthi](https://github.com/Satar2007) | Integrasi proyek, pembayaran, stok, AI integration, testing dan CI. |
| [Dion](https://github.com/dion1727) | Point of Sale dan kasir. |
| [Andika (Dika)](https://github.com/Tayzarrr) | Laporan penjualan dan JSA Intelligence. |
| Afrino Alka Daraya | Shift, absensi dan pengajuan izin. |
| Valentinus | Autentikasi, manajemen akun dan dokumentasi. |

Kontribusi dilakukan melalui branch dan pull request sesuai [panduan kontribusi](CONTRIBUTING.md). Gunakan perubahan kecil yang dapat direview, hindari commit rahasia dan jangan menjalankan pengujian destruktif pada data operasional.

---

<div align="center">
  <strong>JIMNY COFFEE</strong><br />
  <sub>Software Engineering · Business Intelligence · Local AI · Application Security</sub><br />
  <sub>Proyek akademik Informatika — Universitas Sanata Dharma</sub>
</div>
