# Contributing — JIMNY Coffee

Terima kasih atas minat berkontribusi pada proyek akademik JIMNY Coffee. Gunakan branch terpisah dan pull request (PR) ke `main`; perubahan digabungkan setelah review maintainer dan pemeriksaan CI yang relevan.

## Sebelum mulai

- Baca [README](README.md), [panduan instalasi](jimny-coffee/docs/INSTALLATION.md), dan [arsitektur](jimny-coffee/docs/ARCHITECTURE.md).
- Diskusikan perubahan besar dengan tim sebelum mengerjakan implementasi. Untuk kerentanan, ikuti [Security Policy](SECURITY.md), bukan issue publik.
- Gunakan clone pengembangan dengan database kosong atau database testing terisolasi. Jangan menggunakan data operasional, akun aktif, atau kredensial pihak lain.

## Workflow Git

Contoh untuk kontributor yang memiliki akses tulis, dari root clone yang bersih. Jika tidak memiliki akses, gunakan fork dan ajukan PR dari fork.

```bash
git switch main
git pull --ff-only origin main
git switch -c docs/nama-perubahan
# Edit file yang relevan.
git status --short
git diff --check
git diff
# Stage hanya file yang memang dimaksudkan; contoh perubahan dokumentasi:
git add -- README.md
git diff --cached
git commit -m "docs: clarify project documentation"
git push -u origin docs/nama-perubahan
```

Ganti nama branch dan daftar file sesuai pekerjaan. Jangan force-push branch bersama, menimpa tag historis, atau menghapus branch tanpa koordinasi. Jangan menjalankan contoh di atas pada working tree yang berisi perubahan belum disimpan.

| Jenis | Contoh prefix commit |
| --- | --- |
| Dokumentasi | `docs:` |
| Fitur | `feat:` |
| Perbaikan | `fix:` |
| Pengujian | `test:` |
| Refactoring | `refactor:` |

## Review dan kualitas

- Jelaskan alasan perubahan, area terdampak, cara verifikasi, dan keterbatasan dalam PR. Hubungkan issue jika ada.
- Untuk perubahan source, tambahkan atau perbarui test yang relevan. Ikuti [Testing & QA](jimny-coffee/docs/TESTING.md); CI saat ini menjalankan Laravel, JavaScript security test, dan Python ML test.
- Jangan menjalankan migration atau seeder pada database operasional untuk menguji PR. Gunakan database testing terisolasi dan Midtrans Sandbox milik sendiri bila diperlukan.
- Untuk AI, bedakan fakta POS, inference generatif, pembaruan konteks, dan pelatihan model. Jangan mempromosikan model kandidat hanya berdasarkan satu benchmark; lihat [JSA & AI Engineering](jimny-coffee/docs/SMART-ASSISTANT.md).
- Untuk dokumentasi, verifikasi path, tautan, diagram, serta klaim terhadap source dan bukti. Pertahankan aset identitas visual yang disepakati.
- Jangan melaporkan test yang tidak dijalankan sebagai PASS. Cantumkan FAIL dan SKIP beserta batasannya.

## Data dan aset publik

Commit hanya source dan aset yang memang boleh dipublikasikan. Jangan memasukkan `.env`, kredensial, database, hash password, data transaksi, data pribadi, log internal, backup, bobot model privat atau konfigurasi mesin. Gunakan data sintetis dan konfigurasi contoh; periksa screenshot secara visual sebelum publikasi mengikuti [panduan galeri](docs/screenshots/README.md).

Pemeriksaan Git dan CI bukan jaminan bebas kerentanan. Periksa diff dan ikuti review sebelum merge. Riwayat kontribusi sebelumnya tetap tersedia di [arsip progress](docs/progress/).
