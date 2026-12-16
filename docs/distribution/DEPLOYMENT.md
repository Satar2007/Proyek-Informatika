# Deployment self-hosted — checklist bagi operator

Aplikasi didistribusikan sebagai source. Tidak ada hosting atau domain yang disediakan pengembang. Native gunakan Nginx/Apache dengan document root hanya `jimny-coffee/public`, PHP-FPM, MySQL private, database account terpisah, service supervisor, worker dan scheduler. Docker Compose merupakan baseline lokal/privat; reverse proxy TLS harus disiapkan sendiri, dan port web harus tetap private. Jangan jadikan PHP artisan serve sebagai server publik.

- Atur APP_ENV=production, APP_DEBUG=false, APP_URL HTTPS dan SESSION_SECURE_COOKIE=true setelah HTTPS serta konfigurasi trusted proxy tervalidasi. Jangan percaya forwarded headers dari sembarang alamat. Uji HSTS dan CSP enforcement sebelum mengaktifkannya.
- Rotasi kredensial, gunakan backup offsite terenkripsi dengan retention dan restore drill. Cadangkan database, media storage, `.env`/`.env.docker` dan APP_KEY secara terpisah dan aman. Kehilangan APP_KEY dapat merusak data terenkripsi.
- Buat backup konsisten menggunakan `mysqldump --no-defaults --single-transaction --quick --no-tablespaces` dengan `--no-defaults` sebagai argumen pertama, akun backup terbatas dan password prompt (`-p`). Simpan di lokasi privat, hitung SHA256, restore ke database/instance kosong terpisah dan bandingkan data serta skema. Jangan import ke target operasional untuk uji coba.
- Upgrade instalasi yang ada: backup+restore drill, release commit tercatat, review migration, hentikan write/worker/scheduler, migration terkontrol, smoke test dan rollback plan. Installer fresh bukan upgrade tool. Jangan `migrate:fresh` atau `down -v` untuk upgrade. Rollback source harus kompatibel dengan skema; restore operasional memerlukan prosedur dan persetujuan tersendiri.
- Sebelum go-live, uji login seluruh role, transaksi dan pajak, stok, callback Midtrans sandbox, recovery, load dengan worker stack representatif, central alerting, private MySQL, firewall, TLS serta kapasitas. Bukti staging R17 bukan sertifikasi produksi.

## Troubleshooting

- Vite manifest missing: `npm ci --ignore-scripts` kemudian `npm run build`.
- SQLSTATE access denied: pastikan host, grant, database kosong, password dan user benar. Jangan beralih ke root sebagai workaround.
- 419 atau redirect loop: cek APP_URL, HTTPS, proxy trust, APP_KEY dan cookie secure. Jangan mematikan CSRF.
- Ollama gagal: periksa URL privat, nama model dan resource; POS tunai harus diuji independen.
- Docker port conflict: edit port host dan URL secara konsisten. Jangan membunuh service yang tidak terkait.
