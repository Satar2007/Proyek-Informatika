# JIMNY Coffee — Visual Documentation

[README utama](../../README.md) · [Panduan instalasi](../../jimny-coffee/docs/INSTALLATION.md) · [Arsitektur](../../jimny-coffee/docs/ARCHITECTURE.md)

Galeri ini menjelaskan tampilan aplikasi berdasarkan peran pengguna. Screenshot yang telah tersedia di repository adalah dokumentasi historis, bukan hasil capture ulang baseline saat ini.

## Preview historis

Empat gambar berikut adalah pilihan dari arsip September 2026 yang telah ditampilkan pada README proyek. Gambar menunjukkan tata letak UI; nilai penjualan, stok, dan informasi lain pada gambar tidak merepresentasikan kondisi bisnis saat ini.

| Tampilan | Preview |
| --- | --- |
| Kasir / Point of Sale | [Screenshot POS](02-kasir-pos.webp) |
| Owner / Dashboard | [Screenshot Owner](06-owner-dashboard.webp) |
| Admin / Dashboard | [Screenshot Admin](11-admin-dashboard.webp) |
| Menu & Inventory | [Screenshot menu](13-admin-kelola-menu.webp) |

Arsip visual lainnya dipertahankan untuk riwayat pengembangan. Jangan menyebarkan ulang gambar yang belum diperiksa, khususnya halaman akun, kehadiran, dan transaksi.

## Preview baseline berikutnya

Pengambilan screenshot baru perlu dilakukan pada instalasi demo yang terisolasi dari data operasional. Gunakan akun demo, katalog contoh, dan data sintetis; jangan gunakan database asli, kredensial aktif, atau hasil pembayaran yang nyata.

| Tampilan target | Viewport yang disarankan |
| --- | --- |
| Login tanpa input | Desktop 1440 × 900 dan mobile 390 × 844 |
| POS dengan keranjang kosong | Desktop 1440 × 900 dan mobile 390 × 844 |
| Dashboard Owner | Desktop 1440 × 900 |
| Dashboard Admin | Desktop 1440 × 900 |
| Menu & stok | Desktop 1440 × 900 |
| JIMNY Smart Assistant | Desktop 1440 × 900, dengan pertanyaan demo jika diperlukan |

## Pemeriksaan sebelum publikasi

- Pastikan source commit dan lingkungan demo dicatat; pisahkan screenshot historis dari screenshot aktual.
- Gunakan browser tanpa ekstensi, autofill, atau notifikasi pribadi; jangan tampilkan Developer Tools.
- Periksa gambar pada resolusi penuh: nama pelanggan/karyawan asli, email, nomor transaksi, QR pembayaran, token, kredensial, alamat internal, dan data bisnis privat tidak boleh terlihat.
- Gunakan nilai demo yang jelas; jangan menyatakan data historis sebagai transaksi atau performa nyata.
- Jika ada informasi sensitif, ambil ulang gambar dari lingkungan demo atau lakukan redaksi permanen dan periksa kembali hasilnya.
- Jangan commit file log, konfigurasi lingkungan, database, session, atau tangkapan layar mentah yang belum direview.
- Pertahankan banner GIF dan animasi typing original di README; animasi typing menggunakan layanan eksternal dan mungkin tidak tampil jika layanan tersebut tidak dapat diakses.

Screenshot baru belum diambil dalam pembaruan galeri ini. Gambar historis tidak ditimpa atau dipindahkan.
