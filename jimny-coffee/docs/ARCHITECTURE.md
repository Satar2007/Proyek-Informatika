# Arsitektur sistem JIMNY Coffee

[README proyek](../../README.md) · [README aplikasi](../README.md) · [Instalasi](INSTALLATION.md) · [Database dan ERD](DATABASE.md)

**Acuan:** source commit `6fecf7fccf5085b6f8b41333cbcd602941786089` (PR #57). Diagram merangkum desain berdasarkan pembacaan source, bukan hasil tracing seluruh jalur runtime. Target penggunaan yang didokumentasikan adalah pengembangan lokal dari GitHub Clone.

## 1. Gambaran sistem

JIMNY menggunakan aplikasi web Laravel terintegrasi (modular monolith), bukan kumpulan microservice. Blade menghasilkan halaman HTML; JavaScript, Alpine CSP, Tailwind CSS, dan Vite mendukung UI. MySQL menyimpan data bisnis. Midtrans adalah integrasi pembayaran eksternal; Ollama adalah proses inference lokal opsional. Script Python menyediakan pipeline eksperimen, evaluasi dan pengelolaan artefak AI terpisah dari request HTTP biasa.

```mermaid
flowchart TD
    U["Browser: Owner / Admin / Kasir"] --> UI["Blade + JS + Tailwind"]
    UI --> WEB["Laravel web routes"]
    WEB --> AUTH["Auth / role / CSRF / throttle sesuai route"]
    AUTH --> OPS["POS / transaksi / pembayaran"]
    AUTH --> ADM["Menu / stok / akun / shift / izin"]
    AUTH --> BI["Dashboard / laporan"]
    AUTH --> JSA["Smart Assistant controllers"]
    OPS --> DB[(MySQL)]
    ADM --> DB
    BI --> DB
    JSA --> DB
    OPS --> MT["Midtrans Snap / Status API"]
    MT --> WH["Webhook: signature validation"]
    WH --> PS["PaymentStatusService"]
    PS --> DB
    JSA --> AI["Ollama API lokal, opsional"]
    DB -. "ekspor terotorisasi" .-> ML["Python learning / evaluation scripts"]
    ML -. "kandidat melalui review" .-> AI
```

`SecurityHeaders` diterapkan dari bootstrap aplikasi, termasuk pada respons exception yang diproses handler. Webhook tidak melewati autentikasi browser atau CSRF; ia mempunyai verifikasi signature tersendiri. Garis putus-putus menunjukkan jalur pengembangan offline, bukan training pada setiap request.

## 2. Pemetaan source

| Lapisan | File atau direktori | Tanggung jawab |
| --- | --- | --- |
| Routing | [`routes/web.php`](../routes/web.php), [`routes/auth.php`](../routes/auth.php) | Endpoint web, autentikasi, grup role |
| Bootstrap | [`bootstrap/app.php`](../bootstrap/app.php) | Middleware, exception response, pengecualian CSRF webhook |
| Middleware | [`RoleMiddleware`](../app/Http/Middleware/RoleMiddleware.php), [`SecurityHeaders`](../app/Http/Middleware/SecurityHeaders.php) | Otorisasi role dan header HTTP |
| Controller | [`app/Http/Controllers/`](../app/Http/Controllers/) | Validasi request, otorisasi objek, orkestrasi bisnis, respons |
| Domain services | [`app/Services/`](../app/Services/) | Transaksi, stok, pembayaran, analitik dan JSA |
| Persistence | [`app/Models/`](../app/Models/), [`database/migrations/`](../database/migrations/) | Eloquent, skema, relasi dan constraint |
| UI | [`resources/`](../resources/), [`public/`](../public/) | Blade, interaksi JavaScript, aset |
| Offline pipeline | [`scripts/`](../scripts/), [`app/Console/Commands/`](../app/Console/Commands/) | Ekspor, eksperimen, evaluasi, forecasting |
| Quality assurance | [`tests/`](../tests/), [`scripts/tests/`](../scripts/tests/) | Regression dan pengujian tambahan |

## 3. Otorisasi dan modul

| Area | Owner | Admin | Kasir | Controller utama |
| --- | :---: | :---: | :---: | --- |
| `/owner/dashboard`, `/owner/rekap-kehadiran` | Ya | Tidak | Tidak | `OwnerController` |
| `/admin/dashboard`, menu, stok, shift, akun, audit role, persetujuan izin | Tidak | Ya | Tidak | `AdminController`, `MenuController`, `ShiftController`, `AkunController`, `UserRoleAuditController`, `LeaveRequestController` |
| `/kasir`, checkout, payment, aksi transaksi | Tidak | Ya | Ya | `KasirController`, `PaymentController`, `TransactionController` |
| Clock-in/out dan pengajuan izin | Tidak | Ya | Ya | `AttendanceController`, `LeaveRequestController` |
| Profil, laporan, riwayat transaksi | Ya | Ya | Ya | `ProfileController`, `LaporanController`, `TransactionController` |
| JSA insights/chat/AI chat | Ya | Ya | Ya | `SmartAssistantController`, `JimnyLocalAiController` |
| JSA analytics/decisions/intelligence/simulation/owner-v20 | Ya | Ya | Tidak | `SmartAssistantController`, `JimnyIntelligenceController`, `JimnySimulationLabController`, `JimnyOwnerV20Controller` |

Tabel adalah akses kelompok route, bukan izin atas setiap record. Controller masih membatasi data dan aksi berdasarkan pengguna, status transaksi dan aturan bisnis. Analytics/decisions memeriksa role di controller. Kasir wajib memenuhi kondisi absensi untuk checkout; Admin tidak terkena syarat absensi Kasir pada checkout. UI yang menyembunyikan tombol bukan pengganti otorisasi server.

## 4. Checkout: alur bersama

Source: [`KasirController::checkout`](../app/Http/Controllers/KasirController.php), [`TransactionService::buatTransaksi`](../app/Services/TransactionService.php), [`PaymentService::buatPayment`](../app/Services/PaymentService.php).

```mermaid
flowchart TD
    A["POST /kasir/checkout"] --> B["Validasi input, role, absensi Kasir"]
    B --> C["DB transaction: lock actor dan baca receipt idempotensi"]
    C --> D{"Key pernah digunakan?"}
    D -->|"Payload sama"| E["Kembalikan receipt lama"]
    D -->|"Payload berbeda"| F["409 Conflict"]
    D -->|"Tidak / tanpa key"| G["Gabung qty, urutkan menu ID, lock menu, hitung total"]
    G --> H["Buat transaction dan transaction_details"]
    H --> I{"Metode"}
    I -->|Cash| J["Buat payment; validasi uang, kurangi stok, tandai lunas"]
    I -->|QRIS| K["Reservasi stok; buat payment waiting"]
    J --> L["Simpan receipt bila ada key, commit"]
    K --> L
    L --> M["Respons checkout"]
```

- POS mengirim `Idempotency-Key`; header masih opsional untuk klien lama. Key dan payload bisnis tervalidasi disimpan sebagai hash. Pengecekan actor/absensi tetap berlaku pada retry.
- Harga dibaca dari menu pada server; item berulang digabung berdasarkan ID. Pajak pada baseline ini dihitung dengan `round(total * 0.03)`; `grand_total = total + pajak - diskon`. Diskon dan kecukupan stok divalidasi.
- Cash: semua pembaruan bisnis dilakukan di dalam transaksi database checkout, termasuk stok, payment dan transaction. Checkout cash memiliki batas tiga percobaan transaksi pada deadlock/concurrency error yang didukung Laravel; QRIS checkout satu percobaan.
- QRIS: stok yang tersedia untuk dijual berkurang pada reservasi, bukan saat settlement. Checkout awal tidak meminta Snap token; token diminta melalui endpoint pembayaran terpisah.

## 5. Cash dan QRIS

### Pembayaran cash

```mermaid
sequenceDiagram
    participant P as POS
    participant K as KasirController
    participant T as TransactionService
    participant S as StockService
    participant D as MySQL
    P->>K: Checkout cash
    K->>D: Mulai DB transaction dan validasi actor
    K->>T: Buat transaksi dan detail
    T->>D: Lock menu dan simpan harga server
    K->>D: PaymentService membuat payment
    K->>S: Kurangi stok dan catat stock log
    S->>D: Update stok
    K->>D: Simpan paid/success dan receipt bila ada key
    K-->>P: Commit dan respons
```

Uang diterima harus positif dan cukup; kembalian dihitung di server. Kegagalan sebelum commit membatalkan perubahan dalam transaksi tersebut. Cash tidak memanggil Midtrans.

### Pembayaran QRIS

```mermaid
sequenceDiagram
    participant P as POS
    participant K as KasirController
    participant D as MySQL
    participant C as PaymentController
    participant M as Midtrans
    participant W as MidtransWebhookController
    participant S as PaymentStatusService
    P->>K: Checkout QRIS
    K->>D: Transaction + details + reserved stock + waiting payment
    K-->>P: Payment ID
    P->>C: POST /payment/token/{id}
    C->>M: Request Snap token bila diperlukan
    M-->>C: Snap token
    C->>D: Simpan token setelah pengecekan ulang
    C-->>P: Token pembayaran
    alt Notifikasi server
        M->>W: POST /midtrans/notification
        W->>W: Verifikasi signature
        W->>S: Terapkan status terverifikasi
    else Pemeriksaan status oleh aplikasi
        P->>C: POST /payment/check/{id}
        C->>M: Status API
        M-->>C: Status remote
        C->>S: Terapkan status terverifikasi
    end
    S->>D: Lock payment, verifikasi order dan nominal
    alt Settlement valid
        S->>D: Reservasi consumed; payment paid; transaction success
    else Status gagal atau batal terkonfirmasi
        S->>D: Release reservasi dan simpan status terminal
    else Masih menunggu
        S-->>C: Status tetap waiting (contoh jalur polling)
    end
```

Pemeriksaan token menggunakan lock cache dan pemeriksaan ulang status lokal. Request jaringan Midtrans tidak ditahan di dalam transaksi database token. `PaymentStatusService` menolak ketidakcocokan order, nominal, metode atau mata uang non-IDR bila diberikan, dan tidak memproses stok ulang pada status terminal. Settlement terlambat setelah cancel/expire/fail memerlukan rekonsiliasi manual. Pembatalan/expiry mempunyai jalur tambahan untuk memastikan status remote sebelum release; lihat source untuk kondisi lengkap. Callback browser tidak boleh menjadi bukti lunas.

Source: [`PaymentController`](../app/Http/Controllers/PaymentController.php), [`MidtransWebhookController`](../app/Http/Controllers/MidtransWebhookController.php), [`MidtransService`](../app/Services/MidtransService.php), [`PaymentStatusService`](../app/Services/PaymentStatusService.php), [`StockReservationService`](../app/Services/StockReservationService.php).

## 6. AI dan analitik

Endpoint `/smart-assistant/ai-chat` memvalidasi role dan mode simulasi. `JimnyLocalAiController` mendelegasikan Owner/Admin ke `JimnyOwnerV20Controller`. Jalur Kasir mencoba jawaban perubahan hipotetis eksplisit dan live POS facts sebelum inference; pertanyaan penjualan hari ini dibatasi transaksi akun Kasir sendiri. Jalur generatif menggunakan fakta terotorisasi, pembatasan inference, dan fallback. AI bukan otoritas untuk mengubah transaksi, stok atau akun.

- [`JimnyLocalAiController`](../app/Http/Controllers/JimnyLocalAiController.php) dan [`JimnyOwnerV20Controller`](../app/Http/Controllers/JimnyOwnerV20Controller.php): orchestration.
- [`JsaLiveFactResponder`](../app/Services/JsaLiveFactResponder.php), [`JsaBusinessCalculator`](../app/Services/JsaBusinessCalculator.php), [`JsaAnalyticsService`](../app/Services/JsaAnalyticsService.php): fakta dan perhitungan.
- [`JsaConversationContext`](../app/Services/JsaConversationContext.php), [`JsaInferenceGuard`](../app/Services/JsaInferenceGuard.php), [`JsaAnswerValidator`](../app/Services/JsaAnswerValidator.php): pengamanan konteks/inference/jawaban sesuai jalur pemanggilan aktual.
- [`JimnySimulationLabController`](../app/Http/Controllers/JimnySimulationLabController.php): jalur simulasi sintetis terpisah dari transaksi nyata.

Detail learning, kualitas dan batasan model dibahas dalam dokumentasi fase JSA yang tersedia. Model dasar publik dapat dikonfigurasi mengikuti [panduan instalasi](INSTALLATION.md); clone tidak membawa bobot lokal.

## 7. Batasan deployment

Server pengembangan lokal bukan server produksi. MySQL dan Ollama lokal berada di mesin yang menjalankan Laravel; Midtrans membutuhkan jaringan dan konfigurasi Sandbox yang benar. CSP enforcement, HTTPS, beban representatif, dan integrasi pembayaran penuh mempunyai cakupan verifikasi berbeda. Lihat [deployment readiness](deployment-readiness.md) dan [CSP readiness](csp-enforcement-readiness.md). Tidak ada klaim bahwa seluruh jalur atau konfigurasi produksi telah tervalidasi oleh diagram ini.
