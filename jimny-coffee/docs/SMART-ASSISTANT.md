# JIMNY Smart Assistant — AI Engineering

[Project README](../../README.md) · [Arsitektur](ARCHITECTURE.md) · [Instalasi publik](INSTALLATION.md)

Dokumen ini menjelaskan implementasi JSA pada baseline `6fecf7f` (PR #57). JSA adalah sistem hybrid: analitik dan kalkulasi deterministik, pendukung keputusan, serta model bahasa lokal opsional. Source publik tidak menyediakan bobot hasil engineering, data operasional atau konfigurasi privat. Tidak ada klaim bahwa seluruh eksperimen sudah memenuhi syarat deployment produksi.

## 1. Arsitektur inference

```mermaid
flowchart TD
    UI[Blade and JavaScript] --> R[Authenticated AI chat route]
    R --> A{Authorized role and mode}
    A -->|Kasir| K[Cashier controller path]
    A -->|Owner or Admin| O[Owner V20 controller]
    K --> C[Explicit calculation]
    O --> C
    C -->|Matched| D[Deterministic JSON response]
    C -->|Not matched| M{Authorized mode}
    M -->|POS| L[Live fact responder]
    L -->|Matched| D
    L -->|Not matched| F[Scoped POS facts or period comparison]
    M -->|Simulation| S[Synthetic facts only]
    F -->|Verified period comparison| D
    F -->|Generative path| G[Context and inference guard]
    S --> G
    G --> AI[Local Ollama API]
    AI --> V[Response metadata and safe UI rendering]
    AI -->|Unavailable| B[Mode-specific fallback]
    D --> V
    B --> V
```

Diagram bersifat konseptual; jalur Kasir dan Owner berbeda. [`JimnyLocalAiController`](../app/Http/Controllers/JimnyLocalAiController.php) memvalidasi role dan mode, lalu mendelegasikan Owner/Admin kepada [`JimnyOwnerV20Controller`](../app/Http/Controllers/JimnyOwnerV20Controller.php). Kasir tidak boleh mengakses mode simulasi. Jalur deterministik yang cocok dapat mengembalikan JSON tanpa memanggil Ollama. Jalur generatif Kasir menggunakan stream JSON-line, sedangkan Owner V20 menggunakan respons JSON non-streaming. Endpoint diatur di [`routes/web.php`](../routes/web.php).

## 2. Fakta POS dan kalkulasi bisnis

| Intent yang didukung | Metode | Cakupan |
| --- | --- | --- |
| `stok tubruk` (contoh nama menu) | Pencocokan nama menu aktif tanpa membedakan kapital, parameter binding | Stok menu yang cocok secara unik |
| `penerimaan harian` | Agregasi transaksi sukses dan lunas pada hari berjalan | Kasir: transaksi akun sendiri; Owner/Admin: bisnis |
| `3 menu terlaris 7 hari terakhir` | Jumlah porsi, peringkat maksimum tiga menu dalam jendela tujuh hari bergulir | Sesuai cakupan transaksi role |
| Perubahan eksplisit dari angka pengguna | Kalkulator deterministik | Hipotesis pengguna, bukan fakta POS |
| Perbandingan periode yang dikenali | Snapshot Owner V20 dan kalkulator | Owner/Admin, periode yang didukung |

[`JsaLiveFactResponder`](../app/Services/JsaLiveFactResponder.php) tidak memakai riwayat chat sebagai bukti bisnis. Untuk transaksi, penjualan sebelum pajak dihitung dari `total - diskon`; penerimaan termasuk pajak menggunakan `grand_total`. Jika data tidak dapat dibaca, respons menyatakan nilai belum diketahui, bukan nol. Menu tidak ditemukan atau ambigu juga bukan fakta stok terverifikasi.

[`JsaBusinessCalculator`](../app/Services/JsaBusinessCalculator.php), [`JsaExplicitChangeResponder`](../app/Services/JsaExplicitChangeResponder.php), [`JsaVerifiedPeriodComparison`](../app/Services/JsaVerifiedPeriodComparison.php) dan [`JsaAnswerValidator`](../app/Services/JsaAnswerValidator.php) memisahkan kalkulasi dari narasi LLM. Validator perubahan memeriksa klaim arah dan persentase terhadap hasil kalkulator; bukan pemeriksa universal seluruh keluaran LLM. Pembagian dengan basis nol tidak boleh menghasilkan persentase perubahan yang dikarang.

Contoh hipotetis: dari 100 ke 120 porsi berarti kenaikan 20%; angka tersebut bukan transaksi toko.

## 3. Analitik, forecasting dan decision support

| Komponen | Fungsi dan batasan |
| --- | --- |
| [`JsaAnalyticsService`](../app/Services/JsaAnalyticsService.php) | Agregasi histori dan evaluasi WMA-7 eksperimental. Tidak mengotorisasi restok otomatis. |
| [`JimnyOwnerForecast`](../app/Support/JimnyOwnerForecast.php) | Moving Average 28 hari (`mean28`) dan Weekday Blend; pemilihan metode dengan jendela historis dan evaluasi terakhir terpisah. |
| [`JimnyOwnerV20Service`](../app/Services/JimnyOwnerV20Service.php) | Snapshot dan konteks bisnis Owner, perbandingan periode, estimasi dan tindakan pemeriksaan. |
| [`JimnyIntelligenceService`](../app/Services/JimnyIntelligenceService.php) | Konteks intelligence sesuai role. |
| [`JsaDecisionService`](../app/Services/JsaDecisionService.php) | Membaca artefak keputusan dan memeriksa manifest, fingerprint serta integritas sebelum menyajikannya. |
| [`jsa_random_forest.py`](../scripts/jsa_random_forest.py) | Eksperimen Random Forest dengan evaluasi historis; bukan pengganti otomatis baseline deterministik. |
| [`jsa_forecast.py`](../scripts/jsa_forecast.py), [`jsa_restock.py`](../scripts/jsa_restock.py) | Pipeline forecasting dan estimasi persediaan offline. |

Weekday Blend menggunakan 70% rata-rata hari mingguan sejenis dan 30% rata-rata 28 hari. Galat historis dan holdout perlu dibaca bersama jumlah jendela evaluasi; rentang skenario bukan interval probabilitas terkalibrasi. Prediksi horizon 30/365 hari adalah periode bergulir, bukan otomatis bulan/tahun kalender. Saran stok merupakan estimasi kebutuhan porsi menu, bukan pesanan bahan baku atau tindakan pembelian otomatis.

Dataset pengembangan dapat sintetis atau belum diverifikasi asalnya. Hari tanpa transaksi tidak membuktikan permintaan nol. Akurasi pada data simulasi tidak membuktikan akurasi bisnis nyata.

## 4. Model bahasa lokal dan distribusi publik

Controller menggunakan alias `jimny-qwen3:adaptive` melalui API Ollama lokal. Base model engineering adalah Qwen3 4B Instruct; eksperimen Small menggunakan checkpoint Qwen3 0.6B. Alias adalah nama runtime, bukan bukti model telah dilatih ulang.

| Kelompok model | Peran |
| --- | --- |
| Adaptive | Alias yang dirujuk controller untuk inference |
| Security candidate dan rollback | Kandidat/cadangan dalam proses pengembangan |
| Small | Eksperimen QLoRA terpisah, membutuhkan evaluasi semantik |
| Base | Model dasar untuk eksperimen dan percobaan kompatibilitas publik |

Pengguna publik mengikuti [panduan instalasi Ollama opsional](INSTALLATION.md). Jika menggunakan model dasar sebagai alias kompatibilitas, jangan menimpa alias yang telah ada. Model dasar tersebut bukan bobot Adaptive hasil engineering dan kualitas responsnya tidak dianggap setara. POS dan analitik deterministik tidak memerlukan bobot privat atau pipeline training.

## 5. Offline learning dan model lifecycle

```mermaid
flowchart TD
    P[Authorized aggregate POS export] --> E[Daily total and menu CSV]
    E --> S[Dataset snapshot and integrity checks]
    S --> C[Offline context]
    C --> X[Prepare and verify learning examples]
    X --> T{Explicit sandbox training run}
    T --> Q[QLoRA candidate]
    Q --> I[Adapter and candidate checks]
    I --> B[Benchmark and semantic evaluation]
    B --> G[Promotion eligibility review]
    G --> H[Human review required]
```

- [`JsaExport`](../app/Console/Commands/JsaExport.php) menyiapkan ekspor agregat. [`jsa_dataset_manager.py`](../scripts/jsa_dataset_manager.py) membuat snapshot dan memverifikasi integritas. Integritas file tidak sama dengan verifikasi asal data.
- [`Run-JsaUnified.ps1`](../scripts/Run-JsaUnified.ps1) mengorkestrasi ekspor, snapshot, `snapshot-context`, `prepare`, dan `verify`. `-DailyOnly` melewati QLoRA bulanan. Opsi `-SkipModelRefresh` melewati tahap konteks dan contoh. Runner memiliki lock untuk mencegah proses unified paralel.
- [`jsa_qwen3_learning.py`](../scripts/jsa_qwen3_learning.py) membedakan pembaruan konteks offline dari operasi `refresh --apply` yang dapat membuat ulang alias. Runner unified pada baseline ini tidak menjalankan `refresh --apply`.
- [`jsa_qwen3_lora.py`](../scripts/jsa_qwen3_lora.py), [`jsa_qwen3_small.py`](../scripts/jsa_qwen3_small.py) dan [`jsa_qwen3_balanced.py`](../scripts/jsa_qwen3_balanced.py) menyediakan jalur eksperimen pelatihan bobot/adaptor. Runner balanced dapat dijalankan secara sandbox; pelatihan tidak otomatis menjadi model inference aplikasi.
- [`jsa_qwen3_deploy.py`](../scripts/jsa_qwen3_deploy.py) menyediakan proses deployment model yang terpisah. Evaluasi dan persetujuan diperlukan sebelum perubahan model aktif.

Pembaruan snapshot bukan fine-tuning. Penyiapan contoh bukan bukti pelatihan. Perubahan bobot kandidat bukan bukti peningkatan kualitas. Tidak ada jaminan task terjadwal terpasang atau berjalan pada instalasi publik, ataupun bahwa konteks offline terbaru otomatis dikonsumsi oleh inference Laravel.

Script pelatihan/ekspor bukan bagian Quick Start. Gunakan lingkungan sandbox dengan data yang berwenang digunakan, virtual environment terpisah, kapasitas GPU/disk yang memadai dan review eksperimen. Jangan menjalankannya terhadap data operasional tanpa persetujuan.

## 6. AI security dan integritas respons

| Kontrol | Implementasi |
| --- | --- |
| Role dan mode | Validasi role server-side; simulasi hanya Owner/Admin. |
| Isolasi sumber | Mode simulasi menggunakan fakta sintetis dan tidak kembali ke POS ketika dataset gagal. Riwayat POS tidak diteruskan ke mode simulasi. |
| Riwayat tidak tepercaya | [`JsaConversationContext`](../app/Services/JsaConversationContext.php) membungkus riwayat client sebagai data user, bukan pesan assistant terautentikasi. |
| Inference guard | [`JsaInferenceGuard`](../app/Services/JsaInferenceGuard.php) memakai lease aplikasi, pembatasan respons, deadline stream dan pelepasan lock sesuai kepemilikan. Store lock harus kompatibel. |
| Rate limiting dan validasi | Middleware throttle, batas input dan validasi struktur history. |
| Source metadata | `source`, `engine`, `answer_verified`, `fallback` dan metadata khusus jalur deterministik. |
| Rendering | [`jimny-smart-assistant.js`](../resources/js/jimny-smart-assistant.js) membedakan jawaban POS terverifikasi, kalkulasi, perbandingan, AI lokal dan fallback. |

Jawaban generatif tidak otomatis berstatus terverifikasi meskipun konteksnya berasal dari POS. Prompt yang melarang rekayasa angka membantu membatasi perilaku model tetapi bukan jaminan bebas halusinasi atau prompt injection. Tidak ada klaim otorisasi perubahan stok, transaksi atau akun oleh chatbot.

## 7. Evaluasi, quality gate dan promotion gate

| Artefak | Fungsi |
| --- | --- |
| [`jsa_benchmark.py`](../scripts/jsa_benchmark.py) | Benchmark model dan respons bisnis. |
| [`jsa_heldout_benchmark.py`](../scripts/jsa_heldout_benchmark.py) | Evaluasi kasus held-out; independensi data tetap harus dibuktikan. |
| [`jsa_semantic_gate.py`](../scripts/jsa_semantic_gate.py) | Pemeriksaan semantik kandidat. |
| [`jsa_quality_gate_v3.py`](../scripts/jsa_quality_gate_v3.py) | Audit konservatif kutipan jawaban; tidak menghitung skor akurasi baru atau mengizinkan promosi. |
| [`jsa_promotion_gate.py`](../scripts/jsa_promotion_gate.py) | Kelayakan review offline; tidak melakukan deployment atau pergantian alias. |

Kontrak promotion gate mensyaratkan bukti provenance, integritas kandidat, rollback, data held-out independen, tanpa overlap train/eval, minimal 100 kasus, nol kegagalan kritis, peningkatan minimal 5 poin persentase (dibulatkan ke atas dalam jumlah kasus), dan p95 latency kandidat maksimal 1,5 kali incumbent. Gate memeriksa struktur dan nilai bukti yang diberikan, bukan mengautentikasi bukti tersebut. Kelayakan review tidak sama dengan persetujuan promosi.

Bukti historis pada proyek mencakup regresi Laravel/JS/Python dan uji browser staging. Hasil itu bukan skor akurasi LLM. Kandidat Small tidak diklaim telah menggantikan Adaptive atau memenuhi seluruh gate. Evaluasi jawaban lengkap pada data independen dan validasi perangkat target masih diperlukan.

## 8. Pengujian terkait

- [`JsaLiveFactResponderTest`](../tests/Feature/JsaLiveFactResponderTest.php): data harian langsung, cakupan Kasir, stok dan ranking mengabaikan riwayat client yang kedaluwarsa.
- [`JsaContextSecurityTest`](../tests/Feature/JsaContextSecurityTest.php), [`JsaInferenceSecurityTest`](../tests/Feature/JsaInferenceSecurityTest.php): kontrol konteks dan inference.
- [`JsaBusinessAccuracyTest`](../tests/Unit/JsaBusinessAccuracyTest.php), [`JsaExplicitChangeResponderTest`](../tests/Unit/JsaExplicitChangeResponderTest.php): kalkulasi deterministik.
- [`jsa-stream-security.test.cjs`](../tests/JavaScript/jsa-stream-security.test.cjs): pengujian stream dan UI terkait keamanan.
- [`test_jsa_offline_context.py`](../scripts/tests/test_jsa_offline_context.py): snapshot tidak membuat ulang alias model.
- [`test_jsa_promotion_gate.py`](../scripts/tests/test_jsa_promotion_gate.py): kontrak gate kelayakan review.

Inventaris test bukan bukti seluruh test baru saja dijalankan. Gunakan konfigurasi testing dan data terisolasi. Jangan menjalankan suite yang dapat memodifikasi database pada database operasional.

## 9. Catatan fase pengembangan

Dokumen fase lama dipertahankan sebagai arsip engineering. Perintah, scheduler, nama model dan kesimpulan lama tidak otomatis berlaku pada baseline sekarang.

| Topik | Referensi |
| --- | --- |
| Dataset dan konteks | [Self-learning Phase 1](jsa-self-learning-phase1.md), [Phase 2](jsa-self-learning-phase2.md), [AutoLearning Fase 3](JSA-Qwen3-AutoLearning-Fase3.md) |
| Fine-tuning kandidat | [Small Fase 4](JSA-Qwen3-Small-Fase4.md), [Balanced Fase 6](JSA-Balanced-Training-Fase6.md) |
| Integrasi dan kalkulasi | [Laravel Accuracy Fase 7](JSA-Laravel-Accuracy-Fase7.md), [Explicit Calculator Fase 8](JSA-Fase8-Explicit-Calculator.md) |
| Evaluasi dan review | [Semantic Gate Fase 5](JSA-Semantic-Gate-Fase5.md), [Fase 9A/9B](JSA-Fase9A-9B.md), [Review Gate](JSA-Fase9C-Review-Gate.md), [Fase 9D](JSA-Fase9D.md), [Quality Gate V3](JSA-Quality-Gate-V3.md) |

Dokumen ini berdasarkan source, konfigurasi dan catatan fase dalam snapshot Git. Tidak menjalankan ulang training, inference atau evaluasi pada saat penyusunan. Mermaid masih perlu diverifikasi melalui render GitHub.
