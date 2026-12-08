# JIMNY Coffee v3.0.0 — Final Engineering Superset

> Draft release notes. Kandidat tag `v3.0.0-final-superset`. Baseline aplikasi: PR #57 (`6fecf7f`). Tanggal release, target commit final dan status CI harus diverifikasi setelah merge dokumentasi; tag belum diterbitkan saat draft ini disusun.

## Overview

JIMNY Coffee adalah proyek akademik manajemen kedai kopi berbasis Laravel, yang menyatukan transaksi POS, inventaris, pembayaran, analitik bisnis, manajemen karyawan, dan JIMNY Smart Assistant. Edisi ini menyiapkan milestone source publik yang terdokumentasi, bukan persetujuan deployment produksi.

## Highlights

- **Point of Sale & inventory:** pembayaran tunai dan QRIS Sandbox, pencatatan transaksi, reservasi stok, pengelolaan menu dan laporan.
- **Business intelligence:** KPI, perbandingan periode, forecasting statistik dan rekomendasi persiapan stok.
- **Local AI:** fakta POS deterministik, kalkulasi bisnis, inference Ollama opsional dan fallback. Script learning/evaluasi disertakan, tetapi bobot hasil pengembangan tidak didistribusikan melalui clone.
- **Application security:** role dan object authorization, mitigasi SQL injection/XSS, integritas pembayaran, idempotency berbasis kunci, locking, audit role dan security logging. CSP default masih report-only.
- **Documentation:** panduan instalasi publik, arsitektur/ERD, AI, keamanan, pengujian, kontribusi, dan halaman dokumentasi statis. Banner dan animasi original dipertahankan.

## Validation summary

Hasil historis yang dilaporkan tim, bukan pengujian ulang pada commit dokumentasi:

| Lingkup | Hasil |
| --- | --- |
| R8 regression | 551/551 PASS (sebelum PR #56–57) |
| PR #56 targeted | 126/126 PASS |
| PR #57 targeted | 2 PASS, 30 assertions |
| R10 authenticated staging | 37 PASS, 0 FAIL, 4 SKIP (audit gabungan) |
| R11 GET probe | 5 dan 10 worker PASS; 25 worker FAIL terhadap ambang p95 sementara 2.500 ms |

Baca [Testing & QA](../jimny-coffee/docs/TESTING.md) untuk cakupan, reproduksi, lingkungan, dan batasan. Belum ada penerimaan TLS/LAN, mutating browser E2E lengkap, workload produksi representatif, atau validasi seluruh kandidat model. Hasil historis tidak menjamin aplikasi bebas bug atau kerentanan.

## Installation and distribution

Gunakan [GitHub repository](https://github.com/Satar2007/Proyek-Informatika) dan [Installation guide](../jimny-coffee/docs/INSTALLATION.md). Siapkan database dan akun lokal baru serta konfigurasi milik sendiri. Jangan menjalankan seeder atau migration pada data operasional tanpa review dan backup. AI generatif serta Midtrans Sandbox bersifat opsional; model dasar dengan alias kompatibilitas tidak setara dengan model hasil pengembangan.

Release publik hanya mencakup source code dan dokumentasi yang boleh dipublikasikan. Tidak ada database operasional, akun aktif, kredensial, konfigurasi internal atau bobot model privat sebagai aset release. Gunakan clone untuk memperoleh seluruh file terlacak; arsip source otomatis Git dapat mengecualikan file sesuai `.gitattributes`, termasuk `.github` dan `CHANGELOG.md`.

## Further reading

- [Project README](../README.md) dan [Changelog](../CHANGELOG.md)
- [Architecture](../jimny-coffee/docs/ARCHITECTURE.md) dan [Database](../jimny-coffee/docs/DATABASE.md)
- [JSA & AI Engineering](../jimny-coffee/docs/SMART-ASSISTANT.md)
- [Application Security](../jimny-coffee/docs/APPLICATION-SECURITY.md) dan [Security Policy](../SECURITY.md)
- [Deployment readiness](../jimny-coffee/docs/deployment-readiness.md)

## Publication gate (maintainer)

Sebelum membuat tag/release: periksa diff dokumentasi, tautan, screenshot dan rahasia; pastikan review PR serta CI relevan lulus, dan `main` memuat commit yang disetujui. Pastikan tag kandidat belum dipakai, pertahankan tag historis, dan catat SHA target. Ubah status draft/tanggal sesuai hasil aktual dan konfirmasikan kembali catatan release. Jangan memindahkan tag yang telah terbit, mengunggah aset privat, atau menyatakan production-ready hanya karena release source diterbitkan.
