# Instalasi dari clone baru

**Tidak memerlukan database milik pengembang.** Gunakan PHP 8.5, Composer 2, Node 22 (>=22.12), npm, Python 3.11+, dan MySQL 8.x. Pastikan ekstensi PHP pdo_mysql, mbstring, curl, openssl, dom/xml, bcmath, zip, intl, gd dan fileinfo tersedia. PHPUnit memerlukan PDO SQLite jika menjalankan suite pengujian. Versi aktual harus memenuhi lockfile (`composer check-platform-reqs`).

## Native Windows/Linux

1. Clone repository, masuk ke `jimny-coffee`.
2. Administrator MySQL lokal membuat database **baru dan kosong** dan user khusus. Contoh SQL untuk instalasi lokal saja (ganti nama dan password acak; jangan gunakan string contoh sebagai password):

```sql
CREATE DATABASE jimny_kedai CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'jimny_app'@'127.0.0.1' IDENTIFIED BY '<PASSWORD_ACAK_20_KARAKTER_ATAU_LEBIH>';
GRANT ALL PRIVILEGES ON jimny_kedai.* TO 'jimny_app'@'127.0.0.1';
```

3. Windows PowerShell: `powershell -NoProfile -ExecutionPolicy Bypass -File scripts/distribution/install-windows.ps1` (scope proses ini saja). Linux: `bash scripts/distribution/install-linux.sh`. Installer membuat `.env` baru, menginstal dependency sesuai lock, membangun Vite, lalu meminta akun admin, owner, kasir (email berbeda, password kuat, tanpa akun bawaan). Tidak ada menu atau transaksi demo yang ditambahkan. Admin dapat membuat kategori/menu sendiri.
4. `php artisan serve --host=127.0.0.1 --port=8000`, buka `http://127.0.0.1:8000/login`.
5. `python scripts/distribution/health-check.py`. Pada Linux gunakan `python3`.

Installer hanya untuk database kosong berawalan `jimny_`, user non-root, password baru. Bila gagal setelah membuat `.env`, jangan hapus database lama atau menjalankan `migrate:fresh`. Periksa apakah schema masih kosong, perbaiki penyebabnya, jalankan dependency/build yang gagal secara manual, lalu `php artisan jimny:install-fresh` **hanya jika schema kosong**. Jika migrasi sudah sebagian dilakukan, DBA harus meninjau atau membuat database baru terpisah. Jangan jalankan installer pada instalasi lama.

## Docker Compose (opsi)

Butuh Docker Engine/Desktop dengan Compose v2 dan Python 3.11+. Dari `jimny-coffee` jalankan `python scripts/distribution/setup.py docker` (Linux `python3`). Ini menghasilkan `.env.docker` privat dan proyek unik, membangun image dari lockfiles, menyalakan database, meminta tiga akun, lalu menyalakan web. Default bind 127.0.0.1:8080. Port DB tidak dipublikasikan. Jika port konflik, edit `JIMNY_HTTP_PORT` dan `APP_URL` di `.env.docker` sebelum start. Jangan ganti `COMPOSE_PROJECT_NAME` setelah dibuat.

`docker compose --env-file .env.docker ps` untuk status; `docker compose --env-file .env.docker stop` untuk berhenti; `docker compose --env-file .env.docker up -d --wait` untuk restart. Jangan gunakan `down -v` pada data bisnis. Queue dan scheduler tersedia via `docker compose --env-file .env.docker --profile workers up -d --wait` setelah instalasi dan review konfigurasi pembayaran serta JSA. Jangan expose port 8080 langsung ke Internet. Image tags adalah baseline build, pin digest setelah pengujian pada server target.

JSA ML/Python dan Ollama merupakan opsi terpisah, bukan prasyarat login dan POS tunai. Lihat [konfigurasi](CONFIGURATION.md). Docker tidak otomatis mengunduh atau melatih model.
