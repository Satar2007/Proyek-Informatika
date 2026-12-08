# Database dan Entity Relationship Diagram

[README proyek](../../README.md) · [README aplikasi](../README.md) · [Arsitektur](ARCHITECTURE.md) · [Instalasi](INSTALLATION.md)

**Acuan:** 30 file migration pada commit `6fecf7fccf5085b6f8b41333cbcd602941786089`. Dokumen ini merekonstruksi skema target setelah migration dijalankan, bukan dump database atau pengukuran skema langsung. MySQL diperlukan oleh migration reservasi stok dan perubahan enum. Jangan menjalankan migration ulang pada database yang berisi data penting tanpa backup dan peninjauan.

## 1. ERD domain bisnis

Diagram menampilkan 13 tabel domain (termasuk users dan checkout idempotencies). Kolom dipilih untuk memperjelas relasi, tidak semua kolom fisik dicantumkan. PK = primary key; FK = foreign key; UK = unique key. Kolom `actor_id` pada checkout idempotencies adalah referensi logis, bukan FK.

```mermaid
erDiagram
    CATEGORIES ||--o{ MENUS : categorizes
    MENUS ||--o{ TRANSACTION_DETAILS : ordered_as
    TRANSACTIONS ||--o{ TRANSACTION_DETAILS : contains
    TRANSACTIONS ||--o| PAYMENTS : has
    USERS o|--o{ TRANSACTIONS : cashier
    MENUS ||--o{ STOCK_LOGS : tracks
    USERS o|--o{ STOCK_LOGS : creator
    MENUS ||--o{ PRICE_HISTORIES : records
    USERS ||--o{ SHIFTS : assigned
    USERS ||--o{ ATTENDANCES : attends
    SHIFTS ||--o{ ATTENDANCES : schedules
    USERS ||--o{ LEAVE_REQUESTS : requests
    USERS o|--o{ LEAVE_REQUESTS : approves
    USERS o|--o{ USER_ROLE_AUDITS : actor
    USERS o|--o{ USER_ROLE_AUDITS : target
    USERS ||..o{ CHECKOUT_IDEMPOTENCIES : logical_actor

    USERS {
        bigint id PK
        string email UK
        string name
        string role
        string password
    }
    CATEGORIES {
        bigint id PK
        string nama_kategori
    }
    MENUS {
        bigint id PK
        bigint category_id FK
        string nama_menu
        string slug UK
        int harga
        int stok
        int minimum_stok
        boolean is_active
        timestamp deleted_at
    }
    TRANSACTIONS {
        bigint id PK
        bigint user_id FK
        string kode_transaksi UK
        string nama_pelanggan
        int total
        int pajak
        int diskon
        int grand_total
        enum status
        enum payment_status
        string payment_method
        string stock_reservation_status
        string cashier_name_snapshot
        string cashier_role_snapshot
    }
    TRANSACTION_DETAILS {
        bigint id PK
        bigint transaction_id FK
        bigint menu_id FK
        int qty
        int harga
        int subtotal
    }
    PAYMENTS {
        bigint id PK
        bigint transaction_id FK, UK
        string external_id UK
        string metode
        enum payment_status
        text midtrans_snap_token
        int uang_diterima
        int kembalian
        timestamp expired_at
        timestamp paid_at
    }
    STOCK_LOGS {
        bigint id PK
        bigint menu_id FK
        bigint created_by FK
        enum tipe
        int qty_before
        int qty_change
        int qty_after
        string creator_name_snapshot
        string creator_role_snapshot
    }
    PRICE_HISTORIES {
        bigint id PK
        bigint menu_id FK
        int harga_lama
        int harga_baru
        timestamp tanggal_perubahan
    }
    SHIFTS {
        bigint id PK
        bigint user_id FK
        date tanggal
        time jam_masuk
        time jam_keluar
        enum status
    }
    ATTENDANCES {
        bigint id PK
        bigint user_id FK
        bigint shift_id FK
        date tanggal
        timestamp clock_in
        timestamp clock_out
        enum status
    }
    LEAVE_REQUESTS {
        bigint id PK
        bigint user_id FK
        bigint approved_by FK
        date tanggal
        enum status
        text alasan
    }
    USER_ROLE_AUDITS {
        bigint id PK
        bigint actor_user_id FK
        bigint target_user_id FK
        string event
        string old_role
        string new_role
    }
    CHECKOUT_IDEMPOTENCIES {
        bigint id PK
        bigint actor_id
        char key_hash
        char payload_hash
        json response
        timestamp created_at
    }
```

Relasi `logical_actor` tidak menjamin bahwa user masih ada. Relasi `TRANSACTIONS`–`PAYMENTS` maksimum satu payment; FK mengharuskan setiap payment merujuk satu transaksi, tetapi tidak mewajibkan setiap transaksi memiliki payment pada level skema. Kardinalitas detail `0..n` adalah batas skema, sedangkan aturan checkout mewajibkan keranjang tidak kosong.

## 2. Kamus data ringkas

| Tabel | Fungsi | Constraint atau catatan |
| --- | --- | --- |
| `users` | Akun dan role | Email unik; password disimpan sebagai hash oleh model Laravel |
| `categories` | Kategori menu | PK ID |
| `menus` | Katalog, harga, stok tersedia | Slug unik, FK kategori, soft delete |
| `transactions` | Header penjualan | Kode unik; status transaksi, pembayaran, reservasi, snapshot kasir |
| `transaction_details` | Item pembelian | FK transaksi/menu; qty, harga saat transaksi, subtotal |
| `payments` | Pembayaran cash atau QRIS | External ID unik; transaction ID unik; token dan cash fields nullable |
| `stock_logs` | Perubahan stok | Qty sebelum/perubahan/sesudah; snapshot pembuat |
| `price_histories` | Riwayat perubahan harga | FK menu; harga lama/baru |
| `shifts` | Jadwal kerja | Unik `(user_id, tanggal)` |
| `attendances` | Clock-in/out dan kehadiran | FK user dan shift; unik `(user_id, tanggal)` |
| `leave_requests` | Pengajuan izin | FK pemohon; approver opsional |
| `user_role_audits` | Audit perubahan role | Snapshot actor dan target, referensi user nullable, indeks waktu |
| `checkout_idempotencies` | Receipt checkout untuk retry | Unik `(actor_id, key_hash)`; payload hash dan response JSON; tanpa FK actor |

**Pengelompokan:** terdapat 13 tabel domain pada daftar di atas, termasuk users dan checkout idempotencies. Tabel infrastruktur Laravel berjumlah 8 (di luar tabel domain), sehingga skema target berjumlah 21 tabel termasuk `migrations`.

## 3. Tabel infrastruktur Laravel

| Tabel | Kegunaan |
| --- | --- |
| `password_reset_tokens` | Token reset password |
| `sessions` | Session database bila driver database digunakan; user_id terindeks, tanpa FK |
| `cache` | Cache database bila dipilih |
| `cache_locks` | Lock cache database |
| `jobs` | Antrean job |
| `job_batches` | Batch job |
| `failed_jobs` | Riwayat job gagal |
| `migrations` | Catatan migration Laravel, dibuat oleh mekanisme migration |

Tidak semua tabel infrastruktur aktif pada setiap konfigurasi driver. Tidak ada tabel bobot model Ollama atau tabel AI training dalam skema migration ini; pipeline offline dapat menggunakan file artefak terpisah.

## 4. Relasi penghapusan dan integritas historis

| FK | Aturan akhir |
| --- | --- |
| `menus.category_id` → `categories.id` | CASCADE |
| `transaction_details.transaction_id` → `transactions.id` | CASCADE |
| `transaction_details.menu_id` → `menus.id` | CASCADE |
| `payments.transaction_id` → `transactions.id` | CASCADE, UNIQUE |
| `transactions.user_id` → `users.id` | SET NULL |
| `stock_logs.menu_id` → `menus.id` | CASCADE |
| `stock_logs.created_by` → `users.id` | SET NULL |
| `price_histories.menu_id` → `menus.id` | CASCADE |
| `shifts.user_id` → `users.id` | CASCADE |
| `attendances.user_id` → `users.id` | CASCADE |
| `attendances.shift_id` → `shifts.id` | CASCADE |
| `leave_requests.user_id` → `users.id` | CASCADE |
| `leave_requests.approved_by` → `users.id` | SET NULL |
| `user_role_audits.actor_user_id` → `users.id` | SET NULL |
| `user_role_audits.target_user_id` → `users.id` | SET NULL |

Migration September 2026 menambahkan snapshot nama/role dan mengganti FK transaksi serta stock log ke nullable `SET NULL`, agar penghapusan akun tidak secara otomatis menghapus riwayat keuangan. Ini bukan jaminan bahwa semua penghapusan data lain aman: hard delete menu atau transaksi masih memiliki efek cascade sesuai skema. Gunakan alur aplikasi dan backup, bukan operasi SQL manual.

## 5. Status bisnis dan perhitungan

| Field | Nilai pada skema akhir |
| --- | --- |
| `transactions.status` | pending, success, cancelled, expired |
| `transactions.payment_status` | unpaid, paid, expired, failed, cancelled |
| `payments.payment_status` | waiting, paid, expired, failed, cancelled |
| `transactions.stock_reservation_status` | none, reserved, consumed, released (string; aturan layanan, bukan enum DB) |
| `attendances.status` | hadir, terlambat, izin, tidak_hadir |
| `shifts.status` | aktif, selesai, libur |
| `leave_requests.status` | pending, approved, rejected |
| `stock_logs.tipe` | in, out, adjustment |

```mermaid
stateDiagram-v2
    [*] --> none
    none --> reserved: Checkout QRIS
    reserved --> consumed: Settlement terverifikasi
    reserved --> released: Pembatalan atau kegagalan terkonfirmasi
```

Diagram reservasi berfokus pada QRIS baru. Cash tidak menggunakan transisi reservasi ini. Legacy order dengan `none` tidak otomatis memperoleh pengembalian stok. `menus.stok` menyatakan stok tersedia untuk dijual; reserve mengurangi stok, complete tidak mengurangi ulang, release mengembalikan stok. `grand_total` adalah `total + pajak - diskon`; laporan penjualan sebelum pajak dan penerimaan termasuk pajak harus dibedakan.

## 6. Constraint tambahan dan indeks

- `payments_transaction_id_unique`: satu payment maksimal per transaksi.
- `shifts_user_tanggal_unique` dan `attendances_user_tanggal_unique`: satu record per user per tanggal pada masing-masing tabel.
- `checkout_actor_key_unique`: idempotensi per actor dan hash key.
- `stock_logs_created_at_id_index` dan `transactions_created_at_id_index`: indeks gabungan waktu dan ID.
- `ura_target_created_idx` dan `ura_actor_created_idx`: penelusuran audit role per target/actor dan waktu.

Constraint tidak menggantikan validasi bisnis, otorisasi, transaksi DB, maupun pengujian konkurensi.

## 7. Source dan verifikasi

- [Seluruh migration](../database/migrations/), [model Eloquent](../app/Models/), [TransactionService](../app/Services/TransactionService.php), [StockReservationService](../app/Services/StockReservationService.php).
- [Snapshot staf](../database/migrations/2026_09_25_100000_add_staff_snapshots_to_financial_history.php), [FK historis](../database/migrations/2026_09_25_110000_detach_users_from_financial_history.php), [keunikan absensi](../database/migrations/2026_10_26_120000_protect_attendance_shift_uniqueness.php), [satu payment](../database/migrations/2026_11_27_180000_enforce_one_payment_per_transaction.php), [audit role](../database/migrations/2026_11_28_160000_create_user_role_audits_table.php), [idempotensi checkout](../database/migrations/2026_12_01_190000_create_checkout_idempotencies_table.php).

Pada instalasi pengembangan yang sudah dikonfigurasi, gunakan `php artisan migrate:status` untuk membaca status migration; jangan menggunakan `migrate:fresh` sebagai prosedur troubleshooting. Diagram ini tidak mencakup isi record, kredensial, dump data, atau skema lokal yang mungkin berbeda dari migration. Pengujian langsung pada database baru adalah tahap terpisah.
