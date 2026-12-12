# Rencana Kerja Detail – Hari 1, Sesi 2: Skema Inventaris & Master Data

**Referensi:** [PRD Inventaris.md](./PRD%20Inventaris.md) | **Sesi Sebelumnya:** [Sesi 1 - Setup Proyek & Database.md](./Sesi%201%20-%20Setup%20Proyek%20%26%20Database.md)  
**Target Waktu:** Jam 5–8 (4 Jam Efektif)  
**Tujuan Sesi 2:** Membangun seluruh skema database inti inventaris di PostgreSQL beserta model Eloquent, relasi, dan pembatasan akses lokasi (*location scoping*), serta menyediakan halaman CRUD Livewire (menggunakan Volt & Flux UI bawaan starter kit) untuk Master Lokasi, Master Barang, dan Penugasan Lokasi Pengguna.

---

## Tahap 1: Migrasi Skema Database Inti Inventaris (Estimasi: 45–60 Menit)

Mengacu pada **PRD Bagian 5.1 (Struktur Tabel Inti)**, buat migrasi secara berurutan agar *foreign key constraint* di PostgreSQL berjalan bersih:

1. **Tabel `locations`:**
   - `id` (primary key)
   - `code` (`string(50)`, unique) — kode cabang/gudang
   - `name` (`string`) — nama lokasi/cabang
   - `address` (`text`, nullable) — alamat lengkap lokasi
   - `latitude` (`decimal(10, 8)`, nullable) — titik referensi lokasi (opsional)
   - `longitude` (`decimal(11, 8)`, nullable) — titik referensi lokasi (opsional)
   - `is_active` (`boolean`, default `true`)
   - `timestamps`

2. **Tabel Pivot `location_user` (Penugasan Lokasi):**
   - `user_id` (`foreignId` -> `users.id`, `cascadeOnDelete`)
   - `location_id` (`foreignId` -> `locations.id`, `cascadeOnDelete`)
   - Primary key komposit (`['user_id', 'location_id']`) untuk mencegah duplikasi penugasan.

3. **Tabel `items` (Master Barang):**
   - `id` (primary key)
   - `sku` (`string(64)`, unique) — SKU/kode barang
   - `name` (`string`) — nama barang
   - `unit` (`string(32)`) — satuan (`pcs`, `box`, `kg`, dll.)
   - `description` (`text`, nullable)
   - `timestamps`

4. **Tabel `item_stocks` (Saldo Stok Aktual per Lokasi):**
   - `id` (primary key)
   - `location_id` (`foreignId` -> `locations.id`, `cascadeOnDelete`)
   - `item_id` (`foreignId` -> `items.id`, `cascadeOnDelete`)
   - `quantity` (`decimal(15, 2)`, default `0`) — mendukung satuan bulat maupun desimal (`pcs`, `kg`, dll.)
   - `updated_at` (`timestamp`, nullable) — sesuai spesifikasi PRD Bagian 5.1
   - **Unique constraint** pada `['location_id', 'item_id']` (krusial untuk konsistensi saldo per lokasi dan *row-level locking* pada Sesi 3).

5. **Tabel `stock_movements` (Log Transaksi Masuk/Keluar):**
   - `id` (primary key)
   - `reference_number` (`string(64)`, unique)
   - `location_id` (`foreignId` -> `locations.id`, `restrictOnDelete`)
   - `item_id` (`foreignId` -> `items.id`, `restrictOnDelete`)
   - `user_id` (`foreignId` -> `users.id`, `restrictOnDelete`)
   - `type` (`string(10)`) — `IN` / `OUT` (dengan index untuk filter cepat)
   - `quantity` (`decimal(15, 2)`)
   - `notes` (`text`, nullable)
   - `captured_latitude` (`decimal(10, 8)`)
   - `captured_longitude` (`decimal(11, 8)`)
   - `location_accuracy_m` (`double`, nullable)
   - `captured_at` (`timestamp`)
   - `timestamps`
   - Index komposit pada `['location_id', 'type', 'created_at']` untuk performa halaman riwayat & filter.

6. **Tabel `movement_evidences` (Lampiran Bukti Foto/Video):**
   - `id` (primary key)
   - `stock_movement_id` (`foreignId` -> `stock_movements.id`, `cascadeOnDelete`)
   - `media_type` (`string(20)`) — `image` / `video` (menandai tipe per berkas lampiran; 1 transaksi dapat menyimpan banyak baris bukti dengan kombinasi bebas, mis. 3 foto + 1 video)
   - `file_path` (`string`)
   - `mime_type` (`string(100)`)
   - `file_size_bytes` (`unsignedBigInteger`)
   - `timestamps`
   - Index pada `['stock_movement_id', 'media_type']` untuk mempermudah pengambilan daftar foto/video per transaksi.

---

## Tahap 2: Model Eloquent, Enum & Pembatasan Akses Lokasi (Estimasi: 45–60 Menit)

1. **Pembuatan Enum Pendukung (Opsional Rapi):**
   - `App\Enums\MovementType`: `IN`, `OUT` (beserta label & warna badge UI).
   - `App\Enums\EvidenceMediaType`: `Image = 'image'`, `Video = 'video'` (tipe per file lampiran; satu transaksi dapat memiliki kombinasi banyak foto dan/atau video).

2. **Pembuatan Model & Relasi:**
   - `App\Models\Location`:
     - `$fillable`: `code`, `name`, `address`, `latitude`, `longitude`, `is_active`
     - `$casts`: `latitude => 'decimal:8'`, `longitude => 'decimal:8'`, `is_active => 'boolean'`
     - Relasi: `users()` (`belongsToMany`), `itemStocks()` (`hasMany`), `stockMovements()` (`hasMany`)
     - Scope: `scopeActive()`
   - `App\Models\Item`:
     - `$fillable`: `sku`, `name`, `unit`, `description`
     - Relasi: `itemStocks()` (`hasMany`), `stockMovements()` (`hasMany`)
   - `App\Models\ItemStock`:
     - `const CREATED_AT = null;` (karena tabel hanya menyimpan `updated_at`)
     - `$fillable`: `location_id`, `item_id`, `quantity`
     - `$casts`: `quantity => 'decimal:2'`
     - Relasi: `location()` (`belongsTo`), `item()` (`belongsTo`)
   - `App\Models\StockMovement`:
     - `$fillable`: `reference_number`, `location_id`, `item_id`, `user_id`, `type`, `quantity`, `notes`, `captured_latitude`, `captured_longitude`, `location_accuracy_m`, `captured_at`
     - `$casts`: `type => MovementType::class`, `quantity => 'decimal:2'`, `captured_latitude => 'decimal:8'`, `captured_longitude => 'decimal:8'`, `location_accuracy_m => 'float'`, `captured_at => 'datetime'`
     - Relasi: `location()`, `item()`, `user()`, `evidences()` (`hasMany` `MovementEvidence`), serta relasi pembantu `imageEvidences()` dan `videoEvidences()` (filter `media_type` untuk memudahkan pratinjau galeri foto & pemutar video di riwayat).
   - `App\Models\MovementEvidence`:
     - `$fillable`: `stock_movement_id`, `media_type`, `file_path`, `mime_type`, `file_size_bytes`
     - `$casts`: `media_type => EvidenceMediaType::class`, `file_size_bytes => 'integer'`
     - Relasi: `stockMovement()` (`belongsTo`)

3. **Pembaruan Model `App\Models\User` untuk Location Scoping:**
   - Relasi `locations()` (`belongsToMany(Location::class)`) dan `stockMovements()` (`hasMany(StockMovement::class)`).
   - Helper akses lokasi:
     - `accessibleLocationIds(bool $onlyActive = false): Collection` — mengembalikan seluruh ID lokasi untuk `super-admin`, dan hanya ID lokasi pada `location_user` untuk peran lain (`location-admin`, `operator`).
     - `accessibleLocations(bool $onlyActive = false): Builder` — query builder lokasi sesuai akses pengguna.
     - `hasAccessToLocation(int|Location $location): bool` — validasi cepat apakah pengguna berhak mengakses lokasi tertentu (dipakai oleh komponen Sesi 2 & Sesi 3).

4. **Seeder Master Data Contoh (Untuk Pengembangan & Pengujian):**
   - `LocationSeeder`: minimal 2–3 lokasi contoh (mis. `GDG-JKT` / Gudang Pusat Jakarta, `CBG-BDG` / Cabang Bandung, `CBG-SBY` / Cabang Surabaya) secara idempoten.
   - `ItemSeeder`: beberapa barang contoh dengan satuan bervariasi (`pcs`, `box`, `kg`, `unit`) secara idempoten.
   - Pembaruan `UserSeeder` / `DatabaseSeeder`: menugaskan `pic@inventaris.test` dan `operator@inventaris.test` ke lokasi tertentu (mis. `GDG-JKT` untuk `operator`, dan `GDG-JKT` + `CBG-BDG` untuk `pic`) agar pembatasan lokasi langsung dapat diuji.

---

## Tahap 3: Halaman CRUD Livewire – Master Lokasi & Master Barang (Estimasi: 60–75 Menit)

Menggunakan **Livewire Volt** + **Flux UI** (sesuai pola starter kit di `resources/views/livewire/`) serta penyesuaian navigasi di `resources/views/components/layouts/app/sidebar.blade.php`:

1. **Penataan Navigasi & Rute Master Data (`routes/web.php`):**
   - Lindungi rute dengan middleware `auth` dan `permission:...` dari `spatie/laravel-permission`.
   - Tambahkan tautan sidebar yang tampil kondisional sesuai permission (`@can('locations.view')`, `@can('items.view')`, `@can('users.manage')`).

2. **CRUD Master Lokasi (`/locations`):**
   - **Akses:** Dapat dilihat oleh pengguna dengan permission `locations.view` (ter-filter ke lokasi yang ditugaskan bagi non-`super-admin`), sedangkan aksi tambah/ubah/status aktif hanya diizinkan bagi permission `locations.manage` (`super-admin`).
   - **Fitur UI:**
     - Tabel daftar lokasi dengan pencarian (`code`, `name`, `address`), filter status aktif/nonaktif, dan pagination.
     - Form tambah & edit lokasi (modal atau inline panel Flux) dengan validasi: `code` wajib & unik, `name` wajib, `address` opsional, `latitude` (`-90` s.d. `90`, opsional), `longitude` (`-180` s.d. `180`, opsional), `is_active` (boolean).
     - Aksi toggle aktif/nonaktif lokasi (lebih aman daripada hapus permanen bila lokasi sudah memiliki riwayat).

3. **CRUD Master Barang (`/items`):**
   - **Akses:** Dapat dilihat oleh `items.view`, aksi tambah/edit/hapus hanya untuk `items.manage` (`super-admin`).
   - **Fitur UI:**
     - Tabel daftar barang dengan pencarian (`sku`, `name`) dan pagination.
     - Form tambah & edit barang dengan validasi: `sku` wajib & unik, `name` wajib, `unit` wajib (dengan opsi cepat atau input satuan seperti `pcs`, `box`, `kg`, `liter`, `unit`), `description` opsional.
     - Aksi hapus barang dengan pengaman: tolak penghapusan apabila barang sudah tercatat pada `item_stocks` atau `stock_movements`.

---

## Tahap 4: Penugasan Lokasi Pengguna & Ringkasan Dashboard Awal (Estimasi: 45–60 Menit)

1. **Halaman Manajemen Pengguna & Penugasan Lokasi (`/users`):**
   - **Akses:** Middleware `permission:users.manage` (khusus `super-admin`).
   - **Fitur UI:**
     - Tabel pengguna menampilkan nama, email, peran (*role*), status aktif (`is_active`), dan badge lokasi yang ditugaskan.
     - Form tambah/edit pengguna (nama, email unik, password opsional saat edit, pilihan role `super-admin` / `location-admin` / `operator`, status `is_active`) dan **multi-select/checkbox penugasan lokasi (`location_user`)**.
     - Sinkronisasi `syncRoles()` dan `locations()->sync()` secara atomik dalam transaksi database.

2. **Pembaruan Awal Dashboard (`/dashboard`):**
   - Tampilkan ringkasan cepat sesuai akses pengguna: jumlah lokasi yang dapat diakses, daftar barang beserta saldo stok per lokasi (`item_stocks`), dan tombol aksi cepat menuju menu master (atau siap ditautkan ke form transaksi di Sesi 3).
   - Pastikan pengguna `location-admin` dan `operator` hanya melihat data stok dari lokasi yang ditugaskan kepada mereka.

---

## Tahap 5: Migrasi Ulang, Seeding & Verifikasi Sesi 2 (Estimasi: 30 Menit)

1. **Eksekusi Migrasi & Seeder di PostgreSQL (`inventaris_db`):**
   - Jalankan `php artisan migrate:fresh --seed --force` dan verifikasi seluruh 7 tabel inti PRD (`users`, `locations`, `location_user`, `items`, `item_stocks`, `stock_movements`, `movement_evidences`) beserta tabel Spatie terbentuk di PostgreSQL.
2. **Pembuatan & Eksekusi Test Otomatis (PHPUnit):**
   - Uji relasi antar model dan *unique constraint* (`locations.code`, `items.sku`, `item_stocks.(location_id, item_id)`).
   - Uji CRUD Master Lokasi dan Master Barang oleh `super-admin` (tambah, ubah, validasi unik SKU/kode, proteksi hapus barang yang sudah punya histori/stok).
   - Uji manajemen pengguna & penugasan lokasi (`location_user` sync) oleh `super-admin`.
   - Uji otorisasi & *location scoping*:
     - `location-admin` dan `operator` mendapat `403 Forbidden` saat mencoba mengakses rute manajemen master/user (`locations.manage`, `items.manage`, `users.manage`).
     - `User::accessibleLocations()` dan halaman dashboard/lokasi hanya menampilkan lokasi yang ditugaskan untuk `location-admin` dan `operator`, sementara `super-admin` melihat semua lokasi.
3. **Verifikasi Build & Kesiapan Sesi 3:**
   - Pastikan `php artisan test` lulus 100% dan `npm run build` berjalan bersih sebelum melanjutkan ke **Hari 2 – Sesi 3 (Form Transaksi Masuk/Keluar & Tangkap GPS)**.
