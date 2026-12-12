# Riwayat Pengerjaan – Hari 1, Sesi 2: Skema Inventaris & Master Data

**Tanggal Pengerjaan:** 12 Desember 2026  
**Referensi:** [PRD Inventaris.md](./PRD%20Inventaris.md) | [Sesi 2 - Skema Inventaris & Master Data.md](./Sesi%202%20-%20Skema%20Inventaris%20%26%20Database.md)  
**Sesi Sebelumnya:** [Riwayat Pengerjaan - Sesi 1.md](./Riwayat%20Pengerjaan%20-%20Sesi%201.md)  
**Status:** Selesai & Terverifikasi  

---

## 1. Ringkasan Eksekusi

Sesi 2 telah menyelesaikan seluruh skema basis data inti inventaris di PostgreSQL beserta model Eloquent, enum pendukung, mekanisme pembatasan akses lokasi (*location scoping*) pada `User`, halaman CRUD Livewire Volt + Flux UI untuk Master Lokasi, Master Barang, serta Manajemen Pengguna & Penugasan Lokasi, dan ringkasan stok awal di Dashboard.

---

## 2. Rincian Perubahan & File Terkait

### 2.1 Migrasi Skema Database Inti (`database/migrations/`)
Seluruh tabel inti PRD telah dibuat secara berurutan:
1. **[2026_12_12_230200_create_locations_table.php](../database/migrations/2026_12_12_230200_create_locations_table.php)** (`locations`): `id`, `code` (unique, 50), `name`, `address` (nullable), `latitude` (`decimal(10,8)` nullable), `longitude` (`decimal(11,8)` nullable), `is_active` (default `true`), `timestamps`.
2. **[2026_12_12_230210_create_location_user_table.php](../database/migrations/2026_12_12_230210_create_location_user_table.php)** (`location_user`): `user_id` & `location_id` (`cascadeOnDelete`), primary key komposit `['user_id', 'location_id']`.
3. **[2026_12_12_230220_create_items_table.php](../database/migrations/2026_12_12_230220_create_items_table.php)** (`items`): `id`, `sku` (unique, 64), `name`, `unit` (32), `description` (nullable), `timestamps`.
4. **[2026_12_12_230230_create_item_stocks_table.php](../database/migrations/2026_12_12_230230_create_item_stocks_table.php)** (`item_stocks`): `id`, `location_id`, `item_id` (`cascadeOnDelete`), `quantity` (`decimal(15,2)` default `0`), `updated_at`, unique constraint `['location_id', 'item_id']`.
5. **[2026_12_12_230240_create_stock_movements_table.php](../database/migrations/2026_12_12_230240_create_stock_movements_table.php)** (`stock_movements`): `id`, `reference_number` (unique, 64), `location_id`, `item_id`, `user_id` (`restrictOnDelete`), `type` (10), `quantity` (`decimal(15,2)`), `notes` (nullable), `captured_latitude` (`decimal(10,8)`), `captured_longitude` (`decimal(11,8)`), `location_accuracy_m` (`double` nullable), `captured_at`, `timestamps`, serta index `['location_id', 'type', 'created_at']`.
6. **[2026_12_12_230250_create_movement_evidences_table.php](../database/migrations/2026_12_12_230250_create_movement_evidences_table.php)** (`movement_evidences`): `id`, `stock_movement_id` (`cascadeOnDelete`), `media_type` (20), `file_path`, `mime_type` (100), `file_size_bytes` (`unsignedBigInteger`), `timestamps`, serta index `['stock_movement_id', 'media_type']`.

### 2.2 Enum & Model Eloquent
* **Enum:**
  * **[app/Enums/MovementType.php](../app/Enums/MovementType.php):** `IN`, `OUT` dengan `label()` dan `badgeColor()`.
  * **[app/Enums/EvidenceMediaType.php](../app/Enums/EvidenceMediaType.php):** `Image = 'image'`, `Video = 'video'` dengan `label()` (mendukung banyak baris bukti dengan kombinasi bebas per transaksi).
* **Model Baru:**
  * **[app/Models/Location.php](../app/Models/Location.php):** `scopeActive()`, `users()`, `itemStocks()`, `stockMovements()`.
  * **[app/Models/Item.php](../app/Models/Item.php):** `itemStocks()`, `stockMovements()`.
  * **[app/Models/ItemStock.php](../app/Models/ItemStock.php):** `CREATED_AT = null`, `location()`, `item()`.
  * **[app/Models/StockMovement.php](../app/Models/StockMovement.php):** `location()`, `item()`, `user()`, `evidences()`, plus helper `imageEvidences()` dan `videoEvidences()`.
  * **[app/Models/MovementEvidence.php](../app/Models/MovementEvidence.php):** `$table = 'movement_evidences'`, `stockMovement()`.
* **Pembaruan Model User:**
  * **[app/Models/User.php](../app/Models/User.php):** Menambahkan relasi `locations()` dan `stockMovements()`, serta helper *location scoping* `accessibleLocations(bool $onlyActive = false)`, `accessibleLocationIds(bool $onlyActive = false)`, dan `hasAccessToLocation(int|Location $location, bool $onlyActive = false)`.

### 2.3 Seeder Data Awal
* **[database/seeders/LocationSeeder.php](../database/seeders/LocationSeeder.php):** 3 lokasi contoh (`GDG-JKT`, `CBG-BDG`, `CBG-SBY`).
* **[database/seeders/ItemSeeder.php](../database/seeders/ItemSeeder.php):** 5 master barang contoh (`BRG-001` s.d. `BRG-005` dengan variasi satuan `box`, `pcs`, `roll`, `kg`, `unit`).
* **[database/seeders/UserSeeder.php](../database/seeders/UserSeeder.php):** Penugasan lokasi otomatis untuk akun uji coba (`pic@inventaris.test` → `GDG-JKT` & `CBG-BDG`; `operator@inventaris.test` & `inactive@inventaris.test` → `GDG-JKT`).
* **[database/seeders/DatabaseSeeder.php](../database/seeders/DatabaseSeeder.php):** Menjalankan `RolePermissionSeeder`, `LocationSeeder`, `ItemSeeder`, dan `UserSeeder`.

### 2.4 Routing, Navigasi & Halaman Livewire Volt
* **[routes/web.php](../routes/web.php):** Menambahkan rute terproteksi `auth`, `verified`, dan `permission:...`:
  * `locations.index` (`/locations`, `permission:locations.view`)
  * `items.index` (`/items`, `permission:items.view`)
  * `users.index` (`/users`, `permission:users.manage`)
* **[resources/views/components/layouts/app/sidebar.blade.php](../resources/views/components/layouts/app/sidebar.blade.php) & [resources/views/components/app-logo.blade.php](../resources/views/components/app-logo.blade.php):** Menyesuaikan brand `"Inventaris Multi-Lokasi"` dan menu navigasi kondisional `@can(...)`.
* **Komponen Halaman:**
  * **[resources/views/livewire/locations/index.blade.php](../resources/views/livewire/locations/index.blade.php):** Daftar lokasi ter-scope akses pengguna, pencarian *case-insensitive*, filter status, modal tambah/edit, toggle aktif/nonaktif (dengan proteksi `locations.manage` di aksi Livewire).
  * **[resources/views/livewire/items/index.blade.php](../resources/views/livewire/items/index.blade.php):** Daftar barang beserta total saldo stok pada lokasi terakses, pencarian *case-insensitive*, modal tambah/edit, hapus dengan validasi pengaman bila sudah punya stok/transaksi (proteksi `items.manage`).
  * **[resources/views/livewire/users/index.blade.php](../resources/views/livewire/users/index.blade.php):** Manajemen pengguna, peran RBAC, status aktif (cegah nonaktifkan diri sendiri), dan *sync* multi-lokasi `location_user` dalam `DB::transaction` (proteksi `users.manage`).
  * **[resources/views/livewire/dashboard/overview.blade.php](../resources/views/livewire/dashboard/overview.blade.php) & [resources/views/dashboard.blade.php](../resources/views/dashboard.blade.php):** Ringkasan metrik dan tabel saldo stok per lokasi yang otomatis ter-filter ke lokasi yang ditugaskan kepada pengguna (auto-pilih jika pengguna hanya memiliki 1 lokasi aktif).

### 2.5 Pengujian Otomatis
* **[tests/Feature/InventorySchemaTest.php](../tests/Feature/InventorySchemaTest.php):** Menguji *unique constraint* `(location_id, item_id)`, relasi multi-bukti (`3` foto + `1` video dalam 1 `StockMovement`), dan `accessibleLocations()` / `hasAccessToLocation()`.
* **[tests/Feature/MasterDataManagementTest.php](../tests/Feature/MasterDataManagementTest.php):** Menguji CRUD lokasi/barang/pengguna oleh `super-admin`, pengaman hapus barang berstok, penolakan `403` untuk non-`super-admin` pada rute dan aksi mutasi Livewire, serta *scoping* lokasi pada `/locations` dan `/dashboard`.

---

## 3. Hasil Verifikasi Akhir Sesi 2

1. **Build Frontend (`npm run build`):** Sukses (`public/build/manifest.json` ter-build dalam 980ms).
2. **Migrasi & Seeding PostgreSQL (`php artisan migrate:fresh --seed --force`):**
   * Seluruh **10 file migrasi** berstatus `Ran` di `inventaris_db` (`127.0.0.1:5434`).
   * Data ter-seed: `locations=3`, `items=5`, `users=4`, `pic_locs=2`, `op_locs=1`.
3. **Suite Pengujian (`php artisan test`):**
   * **38 test lulus (137 assertions)** pada environment uji `phpunit.xml` (SQLite `:memory:`).

---

## 4. Catatan Teknis untuk Pengembangan Sesi 3 (Transaksi, Media & GPS)

1. **Kompatibilitas Query Search PostgreSQL vs SQLite:** Pencarian teks di komponen Volt memakai `LOWER(kolom) LIKE ?` (alih-alih `LIKE` biasa yang *case-sensitive* di PostgreSQL atau `ILIKE` yang tidak didukung SQLite), sehingga perilaku sama antara database produksi (PostgreSQL) dan database uji (`:memory:` SQLite).
2. **Keamanan Aksi Livewire:** Semua aksi mutasi pada komponen Volt wajib menjaga `abort_unless(Auth::user()?->can(...), 403)` di dalam method komponen (bukan hanya di middleware rute `GET`), karena permintaan aksi Livewire melewati endpoint `/livewire/update`.
3. **Saldo Stok Awal & Transaksi Sesi 3:** `item_stocks` sengaja belum diisi saldo awal pada seeder agar langsung dapat diuji alur **Barang Masuk (`IN`)** dan **Barang Keluar (`OUT`)** beserta *row-level locking* (`lockForUpdate()`) serta unggahan multi-foto/video + koordinat GPS pada Sesi 3.
