# Installation Guide — GitHub Clone

> R18: gunakan [installer distribusi Windows/Linux/Docker](../../docs/distribution/INSTALLATION.md) untuk clone baru. Panduan berikut merupakan jalur manual alternatif; jangan mencampurnya dengan installer fresh.

Panduan Windows / PowerShell untuk instalasi pengembangan baru JIMNY Coffee. Baseline source: merge PR #57 (`6fecf7f`, 6 Desember 2026). Tidak memerlukan data operasional atau model hasil pengembangan kelompok. AI generatif dan QRIS Sandbox adalah integrasi opsional.

[Kembali ke README utama](../../README.md) · [README aplikasi](../README.md)

## 1. Prasyarat

| Software | Kebutuhan |
| --- | --- |
| Git | Clone source |
| PHP | 8.5 direkomendasikan mengikuti CI; lockfile memerlukan minimal 8.4.1, meskipun constraint root `^8.3` |
| Composer | 2.x; gunakan `composer.lock` |
| Node.js & npm | Node 22.12+ pada seri 22 mengikuti CI; Vite mendeklarasikan `^20.19.0 || >=22.12.0` |
| MySQL | 8.0 sebagai baseline CI; Laragon dapat digunakan untuk MySQL lokal |
| Ollama | Opsional untuk inference model bahasa lokal |
| Python | Opsional untuk pipeline AI/ML; CI memakai Python 3.13 |

Ekstensi PHP yang disiapkan CI: `mbstring`, `pdo_mysql`, `dom`, `xml`, `bcmath`, `zip`, `intl`, `gd`. Composer memeriksa persyaratan lengkap termasuk ekstensi transitif.

```powershell
git --version
php -v
composer --version
node --version
npm --version
mysql --version
```

Jika perintah tidak dikenali, periksa PATH atau gunakan terminal Laragon yang sesuai. Pastikan MySQL aktif sebelum inisialisasi database.

## 2. Clone dan instalasi dependensi

Buka PowerShell pada direktori kerja yang diinginkan. Gunakan direktori clone baru.

```powershell
git clone -b main https://github.com/Satar2007/Proyek-Informatika.git
Set-Location .\Proyek-Informatika\jimny-coffee
Test-Path .\artisan
if (-not (Test-Path '.env')) { Copy-Item '.env.example' '.env' }
composer install
composer check-platform-reqs
npm ci
npm run build
```

`Test-Path` harus menghasilkan `True`. Berhenti jika langkah mana pun gagal. Jangan menggunakan `composer update`, `--ignore-platform-reqs`, atau menghapus lockfile sebagai solusi instalasi. Hindari shortcut `composer setup` pada instalasi yang sudah memiliki data atau key, karena script tersebut juga menjalankan key generation dan migration.

## 3. Buat database lokal baru

Melalui administrator MySQL (misalnya terminal MySQL atau HeidiSQL), buat database kosong dan akun database lokal khusus. Contoh SQL berikut memakai nama ilustratif dan placeholder password; ganti password sebelum menjalankan. Jika nama sudah digunakan, pilih nama baru, jangan menimpa database atau akun lama.

```sql
CREATE DATABASE jimny_local_dev CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'jimny_local'@'127.0.0.1' IDENTIFIED BY 'GANTI_DENGAN_PASSWORD_LOKAL_UNIK';
GRANT ALL PRIVILEGES ON jimny_local_dev.* TO 'jimny_local'@'127.0.0.1';
```

Grant ini hanya untuk skema pengembangan tersebut agar migration dapat membuat tabel; bukan grant global atau akun root aplikasi. Sesuaikan host akun dengan konfigurasi MySQL lokal bila diperlukan. Verifikasi database yang baru dibuat memang kosong sebelum migration:

```sql
USE jimny_local_dev;
SHOW TABLES;
```

## 4. Atur environment dan application key

Edit `.env` yang dibuat dari `.env.example`. Contoh nilai untuk instalasi HTTP loopback baru:

```dotenv
APP_NAME="JIMNY COFFEE"
APP_ENV=local
APP_DEBUG=false
APP_URL=http://127.0.0.1:8000
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=jimny_local_dev
DB_USERNAME=jimny_local
DB_PASSWORD="GANTI_DENGAN_PASSWORD_LOKAL_UNIK"
SESSION_DRIVER=database
CACHE_STORE=database
MIDTRANS_IS_PRODUCTION=false
JIMNY_SEED_DEFAULT_USERS=false
```

Gunakan password database yang dibuat sendiri dan pastikan tidak ada `DB_URL` atau environment proses yang mengarahkan koneksi ke database lain. Jangan commit `.env`. Jangan menyalin key atau password dari instalasi lain.

Jika `APP_KEY` kosong pada **instalasi baru**, jalankan:

```powershell
php artisan key:generate
php artisan config:clear
```

Jika key sudah ada, cukup `php artisan config:clear`; jangan mengganti key sembarangan. Verifikasi koneksi efektif (tanpa mencetak password):

```powershell
php artisan tinker --execute="echo config('database.connections.mysql.database');"
php artisan tinker --execute="dump(DB::selectOne('SELECT DATABASE() AS db_name'));"
```

Kedua hasil harus menunjuk database baru yang telah dibuat. Bila berbeda atau koneksi gagal, berhenti dan perbaiki `.env`/konfigurasi. Jangan menjalankan migration atau seeder sebelum database tujuan benar.

## 5. Migration dan akun awal

Hanya pada database kosong yang telah diverifikasi:

```powershell
php artisan migrate
php artisan migrate:status
```

Registrasi publik dinonaktifkan. `DatabaseSeeder` membuat kategori dan katalog awal, serta memanggil `UserSeeder` hanya jika lingkungan `local` dan flag opt-in aktif. Untuk membuat tiga akun pengembangan awal, isi `.env` secara lokal:

```dotenv
JIMNY_SEED_DEFAULT_USERS=true
JIMNY_SEED_DEFAULT_PASSWORD="GANTI_DENGAN_PASSWORD_UNIK_MINIMAL_16_KARAKTER"
```

Pilih password sendiri minimal 16 karakter, bukan nilai contoh, dan jangan menggunakan password akun lain. Lalu jalankan:

```powershell
php artisan config:clear
php artisan db:seed
```

| Role | Email akun awal dari UserSeeder |
| --- | --- |
| Owner | `owner@coffee.com` |
| Admin | `admin@coffee.com` |
| Kasir | `kasir@coffee.com` |

Ketiga akun baru menggunakan password yang ditetapkan secara lokal. `UserSeeder` memakai `firstOrCreate` sehingga tidak mereset akun yang sudah ada. Setelah sukses, set `JIMNY_SEED_DEFAULT_USERS=false`, kosongkan `JIMNY_SEED_DEFAULT_PASSWORD`, lalu jalankan `php artisan config:clear`. Ganti password per akun sebelum digunakan lebih luas. Jangan menjalankan seeder transaksi sintetis pada data penting; `DatabaseSeeder` default tidak memanggil seeder transaksi historis.

## 6. Storage, build dan server lokal

Jika link `public/storage` belum tersedia, jalankan `php artisan storage:link`. Pada Windows, izin pembuatan link mungkin diperlukan; jangan menghapus folder yang sudah berisi aset. Gambar unggahan tidak otomatis ikut Git Clone; tambahkan melalui fitur pengelolaan menu sesuai kebutuhan.

```powershell
npm run build
php artisan serve --host=127.0.0.1 --port=8000
```

Buka <http://127.0.0.1:8000>. Login dengan akun lokal yang dibuat pada langkah 5. Untuk pengembangan frontend dengan hot reload, jalankan `npm run dev` di terminal terpisah. Hentikan server dengan Ctrl+C. Jangan membuka server pengembangan ke internet.

## 7. AI lokal (opsional)

POS dan jawaban fakta yang didukung tidak membutuhkan model bahasa generatif. Dua controller PHP menggunakan `JIMNY_OLLAMA_URL` dan `JIMNY_OLLAMA_MODEL` (default `http://127.0.0.1:11434` dan `jimny-qwen3:adaptive`). Nama model default bukan bobot model yang tersedia dari clone. Anda dapat memilih model yang sudah tersedia tanpa membuat alias; lihat [konfigurasi R18](../../docs/distribution/CONFIGURATION.md).

Untuk percobaan publik, pengguna dapat menggunakan model dasar kompatibel melalui alias lokal **hanya jika alias tersebut belum digunakan**. Aktifkan Ollama pada komputer yang menjalankan Laravel dan periksa `ollama list` serta `ollama help cp`. Jika alias `jimny-qwen3:adaptive` sudah ada, jangan menimpa model tersebut.

```powershell
ollama pull qwen3:4b-instruct
ollama list
```

Jika tag model dasar berhasil tersedia, dan alias target belum ada:

```powershell
ollama cp qwen3:4b-instruct jimny-qwen3:adaptive
ollama list
```

Alias ini **hanya model dasar**, bukan model Adaptive hasil engineering, fine-tuning, atau evaluasi proyek. Kualitas responsnya dapat berbeda. Ketersediaan tag registry bergantung pada Ollama; jika pull gagal atau alias sudah dipakai, jangan mengganti model sembarangan. Jalur fallback dapat digunakan sesuai kemampuan endpoint. LLM bukan sumber kebenaran angka penjualan. Lihat [Ollama](https://ollama.com/) untuk instalasi layanan. Python dan pipeline training tidak diperlukan untuk menjalankan POS.

## 8. Midtrans Sandbox (opsional)

Gunakan akun Sandbox sendiri. Atur nilai lokal dari dashboard sesuai `config/midtrans.php`:

```dotenv
MIDTRANS_IS_PRODUCTION=false
MIDTRANS_SERVER_KEY=
MIDTRANS_CLIENT_KEY=
MIDTRANS_SIGNATURE_SECRET_KEY=
MIDTRANS_LOCK_STORE=database
```

Isi kredensial yang sesuai; nilai kosong bukan konfigurasi QRIS aktif. Signing secret notifikasi terpisah dari Server Key sesuai source; verifikasi ketersediaan dan cara konfigurasi pada akun Sandbox sendiri. Jangan gunakan key produksi. Setelah perubahan, jalankan `php artisan config:clear`. Gunakan [Midtrans Sandbox](https://dashboard.midtrans.com/) dan [dokumentasi Midtrans](https://docs.midtrans.com/).

Endpoint notifikasi `POST /midtrans/notification` membutuhkan HTTPS yang dapat dijangkau Midtrans untuk uji callback nyata. Jangan membuka server pengembangan atau tunnel tanpa pengamanan dan persetujuan. Uji pembayaran tunai terlebih dahulu; pengujian QRIS lengkap bukan bagian wajib instalasi dasar.

## 9. Verifikasi instalasi

- Halaman login terbuka, aset CSS/JS tampil.
- Owner dapat melihat dashboard Owner, Admin dapat melihat dashboard Admin dan POS, Kasir dapat melihat POS.
- Katalog awal tersedia; data penjualan baru memang kosong sebelum transaksi.
- Akses yang tidak sesuai role ditolak.
- Coba pertanyaan `stok tubruk` pada JSA untuk intent yang didukung.
- Pengujian transaksi/absensi hanya pada lingkungan pengembangan sendiri.

## 10. Troubleshooting

| Gejala | Pemeriksaan |
| --- | --- |
| Composer menolak PHP/extension | `php -v`, `php --ini`, `composer check-platform-reqs`; gunakan runtime kompatibel |
| MySQL tidak terkoneksi | Pastikan layanan aktif, host/port, akun khusus dan database benar |
| Vite manifest missing | `npm ci`, `npm run build` dari direktori aplikasi |
| Session/cache table missing | Periksa database efektif dan `php artisan migrate:status`; jangan migrate database yang salah |
| Login gagal | Periksa flag seeder, APP_ENV local, akun dan password yang dipilih sendiri; jangan mereset database |
| Gambar tidak muncul | Periksa `public/storage` dan gambar yang diunggah |
| AI generatif gagal | Periksa layanan Ollama, nama alias, resource mesin; gunakan fallback sesuai endpoint |
| QRIS tidak tersedia | Periksa Sandbox key, signing secret, konektivitas dan konfigurasi notifikasi |
| Port 8000 dipakai | Pilih port loopback lain, sesuaikan APP_URL dan bersihkan config cache |

Jangan gunakan `migrate:fresh`, `db:wipe`, reset password massal atau penghapusan model sebagai troubleshooting rutin. Pengujian otomatis memerlukan database testing dan kredensial yang terpisah (lihat `phpunit.xml` dan `tests/Feature/DatabaseSafetyTest.php`).

## Status validasi

Panduan ini disusun dari `.env.example`, `composer.lock`, `package-lock.json`, `DatabaseSeeder`, `UserSeeder`, `MenuSeeder`, controller AI, konfigurasi Midtrans dan workflow CI pada snapshot baseline. Instalasi clean clone end-to-end pada perangkat baru dan percobaan alias model dasar belum diuji khusus untuk panduan ini. Deployment publik/produksi memerlukan validasi tambahan; lihat [deployment readiness](deployment-readiness.md).
