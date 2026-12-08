# Changelog — JIMNY Coffee

Riwayat milestone terpilih; bukan daftar lengkap setiap commit.

## [Unreleased]

- Penyempurnaan README, kebijakan kontribusi dan keamanan untuk pembaca publik.
- Penyelarasan status dokumentasi dengan release v3.0.0 yang telah diterbitkan.

## [v3.0.0] — 2026-12-08 — Final Engineering Superset

Release publik: [`v3.0.0-final-superset`](https://github.com/Satar2007/Proyek-Informatika/releases/tag/v3.0.0-final-superset), commit `cca4dcd` (PR #58). Baseline aplikasi: PR #57 (`6fecf7f`). Laravel dan Python ML CI pada PR #58: 2/2 lulus.

### Added

- Panduan [instalasi dari GitHub Clone](jimny-coffee/docs/INSTALLATION.md) dengan konfigurasi lokal, database baru, akun opt-in, AI dan Midtrans Sandbox opsional.
- Dokumentasi [arsitektur](jimny-coffee/docs/ARCHITECTURE.md), [database dan ERD](jimny-coffee/docs/DATABASE.md), [JSA](jimny-coffee/docs/SMART-ASSISTANT.md), [keamanan aplikasi](jimny-coffee/docs/APPLICATION-SECURITY.md) dan [testing](jimny-coffee/docs/TESTING.md).
- [Security policy](SECURITY.md), [panduan kontribusi](CONTRIBUTING.md), template pull request dan [indeks screenshot](docs/screenshots/README.md).
- [Official release notes](https://github.com/Satar2007/Proyek-Informatika/releases/tag/v3.0.0-final-superset).

### Changed

- README utama dan README aplikasi diselaraskan dengan baseline PR #57.
- Halaman statis GitHub Pages diperbarui; bukan deployment backend Laravel.
- Banner GIF, animasi typing dan aset visual original dipertahankan. Screenshot historis diberi konteks; capture terbaru belum dilakukan.
- Dokumentasi membedakan fakta POS, inference LLM, pembaruan konteks, pelatihan kandidat dan evaluasi model.
- Catatan pengujian membedakan hasil historis, FAIL, SKIP, serta batasan reproduksi clean clone.

### Scope

Perubahan PR #58 hanya dokumentasi dan halaman statis proyek. Tidak mengubah source aplikasi, migration, test, workflow CI, data operasional atau model AI. Distribusi publik hanya source dan dokumentasi; tidak menyertakan kredensial, database operasional, atau bobot model hasil pengembangan. Status produksi masih memerlukan penerimaan deployment terpisah.

## Milestone aplikasi — Desember 2026

| Referensi | Perubahan utama |
| --- | --- |
| [PR #57](https://github.com/Satar2007/Proyek-Informatika/pull/57) | Dukungan pertanyaan live POS singkat, termasuk stok dan penerimaan harian. |
| [PR #56](https://github.com/Satar2007/Proyek-Informatika/pull/56) | Verifikasi fakta POS, perbaikan UI dan perlindungan offline learning. |
| [PR #55](https://github.com/Satar2007/Proyek-Informatika/pull/55) | R8 local release candidate, termasuk checkout idempotency dan konsolidasi hardening. |

Milestone sebelumnya: [PR #43](https://github.com/Satar2007/Proyek-Informatika/pull/43) memperkuat mitigasi SQL injection; [PR #42](https://github.com/Satar2007/Proyek-Informatika/pull/42) mengintegrasikan payment, stock, account audit dan JSA. Lihat [riwayat commit](https://github.com/Satar2007/Proyek-Informatika/commits/main/) dan [pull requests](https://github.com/Satar2007/Proyek-Informatika/pulls) untuk perubahan lain.

## v2.0-superset-final — 2026-09-30

Tag historis menunjuk ke commit [`df6c96c`](https://github.com/Satar2007/Proyek-Informatika/commit/df6c96c57bcc772b9e0b7ff879fb3458c4257f23), *Merge Valentinus stock and global UI V2*. Tag ini dipertahankan; bukan baseline aplikasi PR #57.
