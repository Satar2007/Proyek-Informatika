# JIMNY Coffee — Laravel Application

Aplikasi Laravel untuk Point of Sale, inventaris, pengelolaan akun dan karyawan, analitik bisnis, dan JIMNY Smart Assistant.

- [README utama proyek](../README.md)
- [Panduan kontribusi](../CONTRIBUTING.md)
- [Changelog](../CHANGELOG.md) · [Draft release notes](../docs/RELEASE-NOTES-v3.0.0.md)
- [Instalasi dari GitHub Clone](docs/INSTALLATION.md)
- [Arsitektur sistem](docs/ARCHITECTURE.md)
- [Database dan ERD](docs/DATABASE.md)
- [Testing & Quality Assurance](docs/TESTING.md)
- [Deployment readiness](docs/deployment-readiness.md)
- [CSP enforcement readiness](docs/csp-enforcement-readiness.md)
- [Application Security](docs/APPLICATION-SECURITY.md)
- [Kebijakan pelaporan kerentanan](../SECURITY.md)
- [Security logging](docs/security-logging.md)
- [JSA & AI Engineering](docs/SMART-ASSISTANT.md)
- [JSA Quality Gate V3](docs/JSA-Quality-Gate-V3.md)

## Struktur aplikasi

| Direktori | Fungsi |
| --- | --- |
| `app/Http/Controllers/` | Penanganan HTTP dan otorisasi terkait fitur |
| `app/Http/Middleware/` | Kontrol role dan security headers |
| `app/Models/` | Model Eloquent |
| `app/Services/` | Layanan bisnis, pembayaran, stok dan JSA |
| `database/` | Migration, factory dan seeder |
| `resources/` | Blade, CSS dan JavaScript |
| `public/` | Aset publik dan entry point web |
| `routes/` | Web, autentikasi dan console routes |
| `scripts/` | AI/ML, evaluasi dan utilitas |
| `tests/` | Unit, feature, JavaScript dan pengujian tambahan |
| `docs/` | Dokumentasi teknis |

## Menjalankan aplikasi

Ikuti [INSTALLATION.md](docs/INSTALLATION.md) terlebih dahulu. Dari direktori `jimny-coffee/`, setelah dependensi, konfigurasi, database dan build selesai:

```powershell
php artisan serve --host=127.0.0.1 --port=8000
```

Akses `http://127.0.0.1:8000`. Server ini untuk pengembangan lokal. Jangan mengunggah `.env`, kredensial, data operasional atau bobot model lokal. Untuk pengujian, gunakan database dan kredensial testing terpisah; jangan menjalankan suite pada database pengembangan yang berisi data penting.
