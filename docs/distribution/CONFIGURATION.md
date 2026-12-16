# Konfigurasi dan personalisasi

Native: edit `jimny-coffee/.env`; Docker: edit `.env.docker` lalu recreate service (`docker compose --env-file .env.docker up -d`). Jangan menyertakan nilai rahasia di Git.

| Variable | Fungsi |
|---|---|
| JIMNY_BRAND_NAME | Nama kedai di halaman login, layout, dashboard, struk dan layar transisi |
| JIMNY_BRAND_LOGO | Path relatif di `public/`, mis. `images/my-coffee.png` |
| JIMNY_BRAND_TAGLINE | Deskripsi di struk |
| JIMNY_BRAND_ADDRESS | Alamat struk, default kosong |
| JIMNY_BRAND_PHONE | Nomor telepon struk, default kosong |
| JIMNY_OLLAMA_URL | Base URL Ollama yang dipercaya operator, default loopback |
| JIMNY_OLLAMA_MODEL | Nama model Ollama yang tersedia |
| MIDTRANS_IS_PRODUCTION | Default false, sandbox |
| MIDTRANS_SERVER_KEY, MIDTRANS_CLIENT_KEY, MIDTRANS_SIGNATURE_SECRET_KEY | Credential dan signing secret sendiri |

Gunakan string dengan spasi dalam kutip ganda sesuai dotenv. Logo harus berupa aset yang Anda punya hak pakai; rebuild image untuk Docker. Gunakan `php artisan config:clear` pada native setelah edit konfigurasi; jika melakukan cache produksi, buat ulang cache. Nama internal JIMNY/JSA pada kode, kelas, dokumentasi, CSS, gambar, dan sebagian teks fitur bukan identitas bisnis dinamis. Pajak tetap 3% sesuai logika dan pengujian R17; ubah hanya dengan perubahan domain dan regression test terpisah. Mata uang tetap IDR.

Ollama native dapat berjalan di 127.0.0.1:11434. Docker memerlukan URL yang dapat dijangkau dari container, misalnya layanan Ollama di jaringan privat yang disiapkan sendiri; jangan expose Ollama ke publik. Model `jimny-qwen3:adaptive` tidak otomatis tersedia; gunakan nama model yang benar-benar dimiliki atau ikuti dokumentasi JSA. Endpoint dan model configurable untuk dua controller PHP; tooling Python/PowerShell lama mempunyai konfigurasi tersendiri. Jalankan training hanya secara eksplisit pada data milik sendiri yang sah, bukan melalui installer. Untuk dependency ML gunakan virtual environment dan `pip install -r scripts/requirements.txt`; validasi kompatibilitas Python/OS secara terpisah.

Pembayaran nyata: jangan mengaktifkan mode production sebelum HTTPS, callback, sandbox, signature, reconciliation, queue/scheduler dan audit operasional lulus. Jangan memakai API key pengembang asli.
