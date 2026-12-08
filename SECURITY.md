# Security Policy — JIMNY Coffee

JIMNY Coffee adalah proyek akademik dengan source code publik. Kebijakan ini berlaku untuk aplikasi dan dokumentasi di repository ini, bukan untuk sistem pihak ketiga. Baseline aplikasi yang didokumentasikan adalah merge PR #57 (`6fecf7f`). Belum ada jaminan dukungan jangka panjang, SLA, atau sertifikasi keamanan produksi.

## Melaporkan kerentanan

- Gunakan fitur private vulnerability reporting pada tab **Security** apabila tersedia dan aktif. Jika tidak tersedia, hubungi maintainer secara privat melalui saluran komunikasi yang disepakati.
- Sertakan versi/commit, komponen terdampak, deskripsi, dampak, kondisi reproduksi minimal pada lingkungan sendiri, serta saran mitigasi bila ada.
- Jangan mengunggah bukti sensitif ke issue, pull request atau komentar publik. Gunakan data sintetis; hapus token, identitas, payload pembayaran, prompt privat, dan informasi internal dari laporan.
- Uji hanya pada salinan lokal atau lingkungan yang secara eksplisit diizinkan. Jangan mengakses akun, data, atau sistem milik pihak lain, mengganggu layanan, atau mengirim transaksi nyata untuk pengujian.
- Koordinasikan pengungkapan dengan maintainer setelah mitigasi ditinjau. Tidak ada tenggat respons yang dijanjikan.

## Ruang lingkup dan batasan

Kontrol aplikasi dijelaskan dalam [Application Security](jimny-coffee/docs/APPLICATION-SECURITY.md). Status deployment dan batasan penerimaan tersedia dalam [deployment readiness](jimny-coffee/docs/deployment-readiness.md). Hasil pengujian terdahulu bukan jaminan bebas kerentanan.

Jangan memublikasikan konfigurasi `.env`, database, kredensial, log, backup, bobot model privat, atau data operasional. Gunakan `.env.example` dan data pengembangan yang dibuat sendiri.
