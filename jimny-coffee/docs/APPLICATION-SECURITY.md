# Application Security

[README utama](../../README.md) · [Kebijakan keamanan](../../SECURITY.md) · [Arsitektur](ARCHITECTURE.md) · [Instalasi](INSTALLATION.md)

Dokumen ini merangkum kontrol pada baseline aplikasi `6fecf7f` (PR #57). Kontrol yang tersedia di source tidak sama dengan bukti kesiapan deployment produksi. Pengujian harus memakai data sintetis dan lingkungan terisolasi.

## 1. Authentication, authorization dan account integrity

Laravel mengelola autentikasi dan session. `RoleMiddleware` menolak akses role yang tidak sesuai; pemeriksaan objek di controller tetap diperlukan agar pengguna tidak mengakses transaksi atau pembayaran di luar otorisasinya. Guest diarahkan ke login, sedangkan pengguna terautentikasi tanpa role yang sesuai menerima 403.

| Area | Kebijakan |
| --- | --- |
| Owner | Dashboard dan laporan bisnis, bukan pengelolaan akun Admin. |
| Admin | Pengelolaan akun, menu, stok, shift, serta POS sesuai route. |
| Kasir | POS dan data operasional sesuai otorisasi; checkout memerlukan presensi aktif yang valid. |
| JSA | Scope data berdasarkan role; mode simulasi dan POS dibedakan. |

Pengelolaan akun mencakup audit pembuatan, perubahan role dan penghapusan, serta proteksi invariant akun. Audit menyimpan informasi identitas yang perlu dibatasi aksesnya. Kebijakan role tidak identik dengan hierarki: Admin dapat mengelola akun Owner sesuai aturan aplikasi. Jangan mengandalkan tombol yang disembunyikan sebagai kontrol akses.

Rujukan: [routes](../routes/web.php), [RoleMiddleware](../app/Http/Middleware/RoleMiddleware.php), [AkunController](../app/Http/Controllers/AkunController.php), [audit role R3](JIMNY-SECURITY-PATCH-R3.md).

## 2. Input, SQL injection dan XSS

- Validasi tipe, panjang, nilai yang diizinkan, dan referensi menu sebelum operasi bisnis.
- Gunakan Eloquent/query builder atau parameter binding untuk nilai input; struktur query dinamis harus dibatasi ke pilihan yang diizinkan.
- `SqlErrorMessage` mengembalikan pesan umum untuk kegagalan PDO/database yang ditangani oleh helper tersebut. Ini bukan sanitasi seluruh jenis exception.
- Blade escaping dan rendering JavaScript yang aman digunakan pada jalur POS dan JSA yang diperkeras. Jangan menyisipkan HTML dari input tanpa kontrol yang sesuai.
- CSP adalah pertahanan tambahan; validasi server, escaping output dan otorisasi tetap wajib.

Rujukan: [SqlErrorMessage](../app/Support/SqlErrorMessage.php), [SQL injection regression](../tests/Feature/SqlInjectionRegressionTest.php), [XSS regression](../tests/Feature/XssRenderingRegressionTest.php), [POS JavaScript regression](../tests/JavaScript/pos-xss.test.cjs).

## 3. Payment integrity dan checkout concurrency

```mermaid
flowchart TD
    A[Permintaan checkout] --> B[Validasi input dan otorisasi]
    B --> C[Transaksi database dan lock]
    C --> D{Cash atau QRIS?}
    D -->|Cash| E[Validasi pembayaran dan stok]
    D -->|QRIS| F[Reservasi stok dan Snap]
    F --> G[Verifikasi status dan notifikasi]
    E --> H[Finalisasi sesuai hasil]
    G --> H
```

- Harga dan stok dihitung/ditangani di backend. Checkout menggunakan transaksi database dan penguncian record terkait. Retry deadlock diterapkan untuk checkout Cash; tidak semua operasi jaringan boleh diulang secara otomatis.
- UI POS mengirim `Idempotency-Key`; request legacy tanpa header masih diizinkan. Kunci yang valid dikaitkan dengan payload dan pengguna. Perlindungan idempotency tidak dapat diasumsikan untuk request tanpa kunci.
- Skema akhir membatasi satu record payment per transaksi. QRIS melibatkan reservasi stok dan transisi status melalui service pembayaran.
- Notifikasi eksternal Midtrans dikecualikan dari CSRF karena bukan request browser; signature wajib diverifikasi menggunakan secret notifikasi yang dikonfigurasi terpisah. Status dan kesesuaian pembayaran diperiksa oleh service sebelum perubahan diterapkan.
- Lock pembuatan Snap token, cancellation dan expiry menggunakan mekanisme bersama. Untuk deployment multiworker gunakan backend lock bersama yang didukung dan uji siklus pembayaran di Sandbox.

Rujukan: [KasirController](../app/Http/Controllers/KasirController.php), [MidtransWebhookController](../app/Http/Controllers/MidtransWebhookController.php), [PaymentStatusService](../app/Services/PaymentStatusService.php), [CheckoutIdempotencyTest](../tests/Feature/CheckoutIdempotencyTest.php), [Midtrans hardening regression](../tests/Feature/MidtransHardeningRegressionTest.php).

## 4. Session, CSRF, rate limiting dan HTTP headers

Konfigurasi session mendukung enkripsi, HttpOnly dan SameSite. Secure cookie bergantung pada konfigurasi dan target HTTPS; jangan menganggap server HTTP pengembangan mempunyai proteksi transport.

Rate limiting diterapkan pada route sensitif, termasuk checkout, pemeriksaan/token pembayaran dan endpoint AI. Proteksi CSRF tetap berlaku untuk request browser yang relevan.

| Header | Status source |
| --- | --- |
| `X-Content-Type-Options` | `nosniff` |
| `X-Frame-Options` | `SAMEORIGIN` |
| `Referrer-Policy` | `strict-origin-when-cross-origin` |
| `Permissions-Policy` | Pembatasan beberapa fitur perangkat |
| CSP | Report-only secara default; enforcement opt-in |
| HSTS | Opt-in, memerlukan production dan request secure |

CSP menggunakan nonce acak per request untuk script yang ditandai secara eksplisit. Report-only tidak memblokir pelanggaran dan tidak memiliki remote report collector. Style inline masih diizinkan untuk kompatibilitas. Uji browser dan layanan eksternal pada target aktual sebelum mengaktifkan enforcement. Jangan melonggarkan script policy sekadar untuk menutupi error.

Rujukan: [SecurityHeaders](../app/Http/Middleware/SecurityHeaders.php), [bootstrap](../bootstrap/app.php), [konfigurasi header](../config/security_headers.php), [CSP readiness](csp-enforcement-readiness.md).

## 5. AI security

JSA menerapkan scope pengguna, isolasi konteks, guard inference dan validasi jawaban bisnis. Live fact responder dan kalkulator deterministik digunakan untuk intent yang didukung; output LLM bukan sumber kebenaran angka POS. Pemisahan data simulasi, data operasional dan learning offline penting untuk integritas jawaban. Mitigasi ini tidak membuktikan kekebalan terhadap prompt injection atau hallucination. Jangan kirim data sensitif yang tidak diperlukan ke model dan jangan memublikasikan log percakapan.

Rujukan: [JSA & AI Engineering](SMART-ASSISTANT.md), [JsaInferenceGuard](../app/Services/JsaInferenceGuard.php), [JsaAnswerValidator](../app/Services/JsaAnswerValidator.php), [context security test](../tests/Feature/JsaContextSecurityTest.php).

## 6. Operational safety, monitoring dan recovery

- Gunakan database pengembangan/testing terpisah dengan akun least privilege. Jangan memakai database operasional untuk suite pengujian atau seeder.
- Seeder default dibatasi oleh environment dan opt-in; ikuti [panduan instalasi](INSTALLATION.md) pada database baru. Jangan mengandalkan password contoh.
- Simpan konfigurasi rahasia di luar Git. Batasi web root ke direktori `public/` dan akses file privat hanya kepada pihak berwenang.
- Security event logger menghasilkan log terstruktur terpisah. Ringkasan lokal melalui `php scripts/security_log_summary.php` membaca agregat dalam batas tertentu, bukan seluruh riwayat tanpa batas. Hasil kosong bukan bukti tidak ada insiden; log bukan sistem alert otomatis atau arsip tamper-proof.
- Lindungi log dan backup, tetapkan retensi, pantau kapasitas penyimpanan, dan lakukan restore drill pada lingkungan terisolasi. Jangan memublikasikan bukti mentah atau data operasional.

Rujukan: [security logging](security-logging.md), [disaster recovery](disaster-recovery.md), [deployment readiness](deployment-readiness.md), [database safety test](../tests/Feature/DatabaseSafetyTest.php).

## 7. Evidence dan release gates

| Area | Bukti source atau pengujian |
| --- | --- |
| Role dan objek | `ValentinusRoleAccessTest`, `ObjectAuthorizationRegressionTest`, `UserRoleAuditTest` |
| SQL dan XSS | `SqlInjectionRegressionTest`, `SqlSecurityAdditionalTest`, `XssRenderingRegressionTest`, `pos-xss.test.cjs` |
| Checkout dan payment | `CheckoutIdempotencyTest`, `MidtransSignatureSecretTest`, `MidtransSnapCancellationTest`, `PaymentTokenHardeningTest` |
| Session dan header | `CsrfSessionSecurityTest`, `HttpSecurityHeadersTest`, `RateLimitingSecurityTest` |
| JSA | `JsaContextSecurityTest`, `JsaInferenceSecurityTest`, `JsaAnswerIntegrityTest`, `jsa-stream-security.test.cjs` |
| Operational safety | `DatabaseSafetyTest`, `JimnySeederSafetyTest`, `SecurityRequestLoggingTest` |

Nama test menunjukkan cakupan pemeriksaan yang tersedia, bukan status PASS baru. R8 regression dan R10 browser audit adalah hasil historis pada lingkup tertentu, bukan pengujian ulang oleh perubahan dokumentasi ini. CSP enforcement telah diuji pada halaman staging tertentu; penerimaan TLS, secure cookies HTTPS, HSTS, QRIS pihak ketiga, konfigurasi deployment, rotasi kredensial, pemantauan permanen dan recovery akhir masih memerlukan validasi. Tidak ada klaim sertifikasi atau bebas kerentanan.

Untuk detail historis, lihat [security patch R3](JIMNY-SECURITY-PATCH-R3.md), [CSP readiness](csp-enforcement-readiness.md), dan [deployment readiness](deployment-readiness.md). Untuk pelaporan, ikuti [security policy](../../SECURITY.md).
