# Testing & Quality Assurance

Dokumen ini memisahkan pengujian yang tersedia di source publik, cakupan CI, dan hasil pengujian lokal historis. Baseline aplikasi: [`6fecf7f`](https://github.com/Satar2007/Proyek-Informatika/commit/6fecf7fccf5085b6f8b41333cbcd602941786089) (merge PR #57). Inventaris diperiksa 8 Desember 2026. Dokumentasi tidak menjalankan ulang acceptance suite dan tidak menyatakan aplikasi siap produksi.

## 1. Test inventory

| Lapisan | Lokasi | Cakupan |
| --- | --- | --- |
| Laravel Feature | [`tests/Feature/`](../tests/Feature/) | Autentikasi, role, transaksi, presensi, stok, laporan, pembayaran, AI dan security regression |
| Laravel Unit | [`tests/Unit/`](../tests/Unit/) | Kalkulator bisnis, forecasting, logging dan komponen individual |
| JavaScript | [`tests/JavaScript/`](../tests/JavaScript/) | Rendering POS dan keamanan stream JSA |
| Python ML | [`scripts/tests/`](../scripts/tests/) | Dataset, forecasting, Random Forest, LoRA, deployment dan evaluation gate |
| Python tambahan | [`tests/test_jimny_audit_regression.py`](../tests/test_jimny_audit_regression.py), [`tests/test_jimny_hardening_static.py`](../tests/test_jimny_hardening_static.py) | Audit dan pemeriksaan static tambahan; di luar discovery CI Python |
| Manual smoke | [`tests/Manual/`](../tests/Manual/) | Concurrency, stock reservation, webhook dan sanity checks; tidak otomatis dijalankan CI |
| UI tambahan | [`tests/ui/`](../tests/ui/) | Pemeriksaan tampilan dan motion; tidak otomatis dijalankan CI |

Contoh regression test penting:

| Area | Referensi |
| --- | --- |
| Isolasi database | [DatabaseSafetyTest](../tests/Feature/DatabaseSafetyTest.php) |
| Checkout berulang | [CheckoutIdempotencyTest](../tests/Feature/CheckoutIdempotencyTest.php) |
| Midtrans | [MidtransHardeningRegressionTest](../tests/Feature/MidtransHardeningRegressionTest.php), [MidtransSignatureSecretTest](../tests/Feature/MidtransSignatureSecretTest.php), [MidtransSnapCancellationTest](../tests/Feature/MidtransSnapCancellationTest.php) |
| Akses objek dan role | [ObjectAuthorizationRegressionTest](../tests/Feature/ObjectAuthorizationRegressionTest.php), [UserRoleAuditTest](../tests/Feature/UserRoleAuditTest.php) |
| SQL injection dan XSS | [SqlInjectionRegressionTest](../tests/Feature/SqlInjectionRegressionTest.php), [XssRenderingRegressionTest](../tests/Feature/XssRenderingRegressionTest.php) |
| Security headers | [HttpSecurityHeadersTest](../tests/Feature/HttpSecurityHeadersTest.php) |
| Integritas AI | [JsaLiveFactResponderTest](../tests/Feature/JsaLiveFactResponderTest.php), [JsaAnswerIntegrityTest](../tests/Feature/JsaAnswerIntegrityTest.php), [JsaInferenceSecurityTest](../tests/Feature/JsaInferenceSecurityTest.php) |
| Evaluasi model | [Promotion gate test](../scripts/tests/test_jsa_promotion_gate.py), [Semantic gate test](../scripts/tests/test_jsa_semantic_gate.py) |

## 2. Continuous integration

Workflow: [`.github/workflows/ci.yml`](../../.github/workflows/ci.yml). Trigger: pull request ke `main`, push ke `main`, dan `workflow_dispatch`. Kedua job menggunakan Ubuntu 24.04 dengan izin repository `contents: read`.

| Job | Environment dan langkah |
| --- | --- |
| Laravel Tests | PHP 8.5, Composer 2, Node.js 22, MySQL 8.0; menyiapkan environment testing, install dependency, generate key, build Vite, menjalankan dua JS security test, migration database khusus test, kemudian `php artisan test --no-ansi` |
| Python ML Tests | Python 3.13; install `scripts/requirements.txt`, lalu `python -B -m unittest discover -s scripts/tests -p 'test_*.py' -v` |

CI tidak otomatis menjalankan Playwright staging, load test, pembayaran eksternal, GPU training, manual smoke, atau suite Python tambahan di `tests/`. Status aktual setiap run dapat diperiksa di [GitHub Actions](https://github.com/Satar2007/Proyek-Informatika/actions). Workflow yang tersedia bukan bukti bahwa run terbaru berhasil.

```mermaid
flowchart TD
    A[Push main / Pull request / Manual dispatch] --> B[Laravel Tests]
    A --> C[Python ML Tests]
    B --> D[Install dependencies and build Vite]
    D --> E[JavaScript security tests]
    E --> F[Dedicated test database migration]
    F --> G[PHPUnit Feature and Unit]
    C --> H[Install Python dependencies]
    H --> I[unittest scripts/tests]
```

## 3. Reproduksi pada clean clone

Ikuti [Installation guide](INSTALLATION.md). Jalankan suite di clone atau lingkungan pengujian terpisah, bukan folder operasional. Gunakan PHP/Node/Python yang kompatibel dengan lockfile dan CI. Seluruh perintah di bawah dijalankan dari `jimny-coffee/`.

### 3.1 PHP dan MySQL

**Peringatan:** Feature tests dapat melakukan migration, menghapus atau mengisi ulang tabel. Nama database yang benar saja tidak membuktikan isolasi. Siapkan database MySQL kosong `satar_integrated_test` pada instance test, dengan akun khusus yang haknya terbatas pada database itu dan tanpa akses ke schema operasional. Jangan menggunakan kredensial produksi atau root. Jangan memakai database testing lama yang berisi data penting.

Dalam clone khusus test, siapkan `.env` lokal dengan key baru, `APP_ENV=testing`, `DB_CONNECTION=mysql`, host/port test, `DB_DATABASE=satar_integrated_test`, username/password test, `DB_URL` kosong, `CACHE_STORE=array`, `SESSION_DRIVER=array`, `QUEUE_CONNECTION=sync`, `MAIL_MAILER=array` dan `MIDTRANS_IS_PRODUCTION=false`. Jangan memasukkan kredensial Midtrans aktif. Pastikan tidak ada konfigurasi `.env.testing`, cache Laravel, atau environment process yang menimpa target. `phpunit.xml` mengatur nilai testing tetapi tidak menggantikan verifikasi hak akses database.

Setelah menginstal dependency dan sebelum menjalankan tes yang memodifikasi data, periksa database/akun yang efektif secara read-only pada MySQL (termasuk `SELECT DATABASE(), CURRENT_USER();` dan `SHOW GRANTS;`). Verifikasi target Laravel melalui konfigurasi testing dan periksa bahwa koneksi hanya memiliki akses pada schema test. Jika tidak dapat memastikan isolasi, hentikan pengujian. Tidak perlu membagikan hasil grant atau kredensial.

```powershell
php artisan optimize:clear --env=testing
php artisan test --filter=DatabaseSafetyTest
```

[DatabaseSafetyTest](../tests/Feature/DatabaseSafetyTest.php) memeriksa environment, driver dan nama database. Tes ini merupakan pemeriksaan tambahan, bukan pengganti pembatasan grant. Hanya setelah seluruh preflight di atas lulus pada clone terisolasi:

```powershell
npm ci
npm run build
php artisan migrate --env=testing
php artisan test --no-ansi
```

Hentikan bila muncul kesalahan. Jangan memperbaiki masalah test dengan `migrate:fresh` pada database operasional, mengubah assertion agar lulus, atau menjalankan seeder transaksi nyata.

### 3.2 JavaScript security tests

Perintah yang sama dengan CI (Node.js 22):

```powershell
node --test tests/JavaScript/pos-xss.test.cjs tests/JavaScript/jsa-stream-security.test.cjs
```

### 3.3 Python ML tests

Gunakan Python 3.13 seperti CI dan virtual environment baru. Suite ini tidak mengharuskan pelatihan model produksi atau menyalakan Ollama. Jalankan dari clone terpisah tanpa runtime privat:

```powershell
python -m venv .venv-test
.\.venv-test\Scripts\python.exe -m pip install -r scripts/requirements.txt
.\.venv-test\Scripts\python.exe -B -m unittest discover -s scripts/tests -p 'test_*.py' -v
```

Eksperimen GPU memiliki dependency khusus; lihat [JSA & AI Engineering](SMART-ASSISTANT.md). Jangan menjalankan learning runner atau promosi kandidat hanya untuk mengulang CI.

**Batasan clean clone:** dua pemeriksaan `ExportSafetyTests` dalam `tests/test_jimny_hardening_static.py` merujuk pada utilitas `JIMNY-DB-EXCEL-EXPORT/Export-All-To-Excel.php` yang tidak ada pada snapshot source publik. Suite tambahan ini bukan bagian CI Python. Jangan menganggap seluruh tes tambahan dapat direproduksi dari clone; rekonsiliasi fixture/utility tersebut memerlukan perubahan terpisah yang direview. Tidak ada perubahan test pada pembaruan dokumentasi ini.

## 4. Hasil pengujian historis

Ringkasan berikut berasal dari hasil lokal yang dilaporkan tim pada 6–7 Desember 2026. Laporan mentah staging tidak disertakan dalam source publik. Angka tidak digabungkan karena baseline, skenario dan jenis pemeriksaan dapat berbeda atau tumpang tindih.

| Bukti | Hasil | Baseline / lingkup |
| --- | --- | --- |
| [R8 / PR #55](https://github.com/Satar2007/Proyek-Informatika/pull/55) regression | 551/551 PASS: 275 Laravel, 70 JS, 206 Python | Baseline R8 sebelum perbaikan PR #56–57; bukan full regression ulang pada HEAD PR #57 |
| [PR #56](https://github.com/Satar2007/Proyek-Informatika/pull/56) targeted | 126/126 PASS: 37 PHP, 72 JS, 17 Python | Live POS facts, offline learning dan UI regression terpilih |
| [PR #57](https://github.com/Satar2007/Proyek-Informatika/pull/57) targeted | 2 PASS, 30 assertions | Pertanyaan POS singkat, ditambah verifikasi browser Kasir |
| R10 guest | 11/11 PASS | Login, akses guest, pemeriksaan viewport mobile |
| R10 authenticated staging | 37 PASS, 0 FAIL, 4 SKIP | Source PR #57; pemeriksaan gabungan R9/R10/R15, termasuk role, CSP, page errors, asset lokal dan integritas lingkungan; bukan 37 test case browser murni |
| R11 bounded GET | Lihat tabel berikut | Guest GET pada PHP development server Windows; bukan workload bisnis representatif |

R10 authenticated memeriksa halaman Owner/Admin/Kasir, akses terlarang lintas role, dan CSP enforced pada halaman staging tertentu. Pengujian tidak mencakup checkout/absensi yang memodifikasi data, seluruh aset pihak ketiga, HTTPS LAN atau real payment. Empat SKIP: TLS/LAN, mutating E2E/third-party assets, GET load rerun, representative concurrent business workload.

### R11 — bounded GET load probe

| Worker | Permintaan | Error HTTP/request | p95 | Status terhadap ambang sementara 2.500 ms |
| ---: | ---: | ---: | ---: | --- |
| 5 | 10 | 0 | 483,0 ms | PASS |
| 10 | 20 | 0 | 1.378,3 ms | PASS |
| 25 | 50 | 0 | 3.134,2 ms | FAIL |

Pengujian dihentikan setelah ambang gagal; eskalasi berikutnya tidak dijalankan. Nol error bukan berarti latency lulus. Hasil tidak menetapkan kapasitas maksimum aplikasi karena PHP development server Windows bukan deployment multi-worker representatif. Jangan mengubah ambang setelah pengujian hanya agar hasil menjadi PASS.

## 5. Status readiness dan tindak lanjut

| Area | Status |
| --- | --- |
| R8 baseline regression | PASS historis; full suite pada baseline setelah PR #57 belum dibuktikan ulang |
| R9 CSP | Enforcement diuji terbatas di staging; TLS/LAN belum tervalidasi |
| R10 browser | PASS untuk cakupan yang dijalankan; mutating E2E dan aset pihak ketiga belum lengkap |
| R11 performance | FAIL pada ambang sementara 25 worker; workload representatif belum diuji |
| R12 monitoring | Logging/monitoring dasar diperiksa; delivery alert permanen dan kebijakan retensi masih perlu verifikasi |
| R13 AI candidate | GPU smoke dan tooling tidak membuktikan kandidat lolos quality gate; full QLoRA/semantic acceptance belum selesai |
| R14 credentials | Hardening konfigurasi produksi serta rotasi kredensial perlu validasi |
| R15 recovery | Backup dan integritas pernah diperiksa; restore drill independen dan deployment final belum tervalidasi |

`PASS` berarti pemeriksaan yang ditetapkan lulus dalam lingkungan tertentu; `FAIL` berarti kriteria gagal; `SKIP` berarti tidak dijalankan atau prasyarat tidak tersedia. SKIP tidak dihitung sebagai PASS. Hasil test historis bukan jaminan keamanan atau kualitas produksi. Lihat juga [Application Security](APPLICATION-SECURITY.md), [Deployment readiness](deployment-readiness.md) dan [Disaster recovery](disaster-recovery.md).

## 6. Standar bukti untuk kontribusi berikutnya

Untuk setiap PR yang memengaruhi aplikasi, catat commit, tanggal, versi runtime, lingkungan, perintah, cakupan, hasil PASS/FAIL/SKIP, exit code dan keterbatasan. Gunakan fixture sintetis, bukan data operasional. Redaksi password, token, identitas pengguna, log mentah sensitif dan konfigurasi internal sebelum publikasi. Jangan menjumlahkan assertions, test cases dan pemeriksaan audit sebagai satu metrik yang sama. Perubahan dokumentasi diperiksa dengan diff, tautan, render Markdown/Mermaid dan audit informasi privat; tidak memerlukan perubahan data operasional.
