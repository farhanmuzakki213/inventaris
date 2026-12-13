# Rencana Kerja Detail: Pembersihan Hasil Kerja Tahap 1 yang Tidak Digunakan

**Tanggal Penyusunan:** 13 Desember 2026  
**Referensi:** [PRD Inventaris.md](../Tahap1/PRD%20Inventaris.md) | [PRD Inventaris lanjutan.md](./PRD%20Inventaris%20lanjutan.md) | [Rencana Kerja Tahap 2.md](./Rencana%20Kerja%20Tahap%202.md)  
**Basis Codebase:** Setelah selesainya Tahap 2 Sesi 4 (65 test lulus, 20 migrasi aktif)  
**Tujuan:** Menghapus seluruh modul, skema, rute, tampilan, seeder, dan pengujian domain stok Tahap 1 yang sudah tidak digunakan pada domain Event Tahap 2 tanpa mengganggu fondasi bersama (PostgreSQL, Auth Multi-URL, RBAC 6 role, Settings, Upload, GPS, serta seluruh fitur Tahap 2).

---

## 1. Inventarisasi Aset: Dipertahankan vs. Dihapus

### 1.1 Komponen Fondasi yang Tetap Dipertahankan (Jangan Dihapus)
* **Konfigurasi & Infrastruktur:** `.env`, `config/livewire.php`, `config/permission.php`, `config/auth_portals.php`, `bootstrap/app.php`, `database/factories/UserFactory.php`.
* **Migrasi Inti & RBAC:**
  * `0001_01_01_000000_create_users_table.php` (memuat kolom `is_active` untuk Auth Tahap 2)
  * `0001_01_01_000001_create_cache_table.php`
  * `0001_01_01_000002_create_jobs_table.php`
  * `2026_12_12_223655_create_permission_tables.php`
  * Seluruh 9 migrasi domain event Tahap 2 (`2026_12_13_100000` s.d. `2026_12_13_100080`).
* **Model `User` (Bagian Umum & Tahap 2):** `scopeActive()`, `HasRoles`, `initials()`, `eventLocationAssignments()`, `assignedEventLocations()`, `fieldMembersCreated()`, `accessibleEventLocations()`, `accessibleEventLocationIds()`, `hasAccessToEventLocation()`.
* **Helper & Komponen Bersama:** `app/Services/Concerns/HandlesGpsAndPublicStorage.php`, `resources/views/components/gps-capture-box.blade.php`, layout `components/layouts/app/*`, `auth/*` (kecuali `register.blade.php` opsional), `settings/*`, `partials/*`.
* **Seluruh Fitur & Test Tahap 2:** `RolePermissionSeeder`, `UserSeeder`, `EventDemoSeeder`, `EventSchemaTest`, `RoleAuthPortalTest`, `RbacSetupTest`, `AdminEventManagementTest`, `AttendanceWorkflowTest`, `ActivityDocumentationTest`, `ActivityReviewWorkflowTest`, `MonitoringDashboardAndDownloadTest`, serta suite `Auth/*`, `Settings/*`, dan `DashboardTest`.

### 1.2 Daftar Komponen Tahap 1 yang Tidak Digunakan (Target Penghapusan)
1. **Rute Legacy (`routes/web.php`):** `locations.index`, `items.index`, `users.index`, `movements.index`, `movements.create`.
2. **Tampilan Livewire Legacy (`resources/views/livewire/`):**
   * `locations/index.blade.php`
   * `items/index.blade.php`
   * `users/index.blade.php` (digantikan `admin/users/index.blade.php`)
   * `movements/index.blade.php`
   * `movements/create.blade.php`
   * `dashboard/legacy-stock-overview.blade.php`
   * Penyederhanaan `resources/views/dashboard.blade.php` (langsung merender `<livewire:dashboard.overview />`).
   * *(Opsional)* `resources/views/livewire/auth/register.blade.php` (rute `/register` sudah dinonaktifkan pada Tahap 2 Sesi 1).
3. **Service, Enum & Model Domain Stok (`app/`):**
   * `app/Services/StockMovementService.php`
   * `app/Enums/MovementType.php`, `app/Enums/EvidenceMediaType.php`
   * `app/Models/Location.php`, `app/Models/Item.php`, `app/Models/ItemStock.php`, `app/Models/StockMovement.php`, `app/Models/MovementEvidence.php`
   * Method legacy di `app/Models/User.php`: `locations()`, `stockMovements()`, `accessibleLocations()`, `accessibleLocationIds()`, `hasAccessToLocation()`.
4. **Seeder Legacy (`database/seeders/`):**
   * `LegacyTahap1Seeder.php`, `LocationSeeder.php`, `ItemSeeder.php`.
5. **Migrasi & Tabel Database Legacy (`database/migrations/`):**
   * `2026_12_12_230200_create_locations_table.php`
   * `2026_12_12_230210_create_location_user_table.php`
   * `2026_12_12_230220_create_items_table.php`
   * `2026_12_12_230230_create_item_stocks_table.php`
   * `2026_12_12_230240_create_stock_movements_table.php`
   * `2026_12_12_230250_create_movement_evidences_table.php`
   * `2026_12_12_235000_add_verification_columns_to_stock_movements_table.php`
6. **Pengujian Legacy (`tests/Feature/`):**
   * `InventorySchemaTest.php`, `MasterDataManagementTest.php`, `StockMovementTransactionTest.php`, `MovementHistoryAuditTest.php`.
7. **Sisa Storage / Artefak Lokal:**
   * `database/database.sqlite` (sisa starter kit sebelum koneksi diarahkan ke PostgreSQL).
   * Direktori media stok uji coba `storage/app/public/evidences` (jika ada).
   * Sisa role/permission/user Tahap 1 di PostgreSQL `inventaris_db` (`super-admin`, `location-admin`, `operator`, `locations.*`, `items.*`, `stocks.view`, `movements.*`) bila sebelumnya pernah ter-seed di sesi Tahap 1.

---

## 2. Tahapan Eksekusi Pembersihan (Estimasi Total: 60–75 Menit)

### Tahap 1: Backup & Verifikasi Baseline (5 Menit)
1. Pastikan seluruh perubahan Tahap 2 sudah ter-commit atau tercatat bersih di `git status`.
2. Jika ada data event demo/uji di PostgreSQL (`inventaris_db`) yang ingin tetap disimpan, putuskan strategi database untuk Tahap 4 (lihat **Tahap 4** di bawah: apakah memakai migrasi `dropIfExists` tanpa menghapus data event, atau `migrate:fresh --seed` untuk reset bersih).

### Tahap 2: Pembersihan Rute, View Livewire & Dashboard (15 Menit)
1. **Perbarui `routes/web.php`:**
   * Hapus definisi rute:
     * `locations` (`locations.index`)
     * `items` (`items.index`)
     * `users` (`users.index`)
     * `movements` (`movements.index`)
     * `movements/create` (`movements.create`)
2. **Perbarui `resources/views/dashboard.blade.php`:**
   * Hapus pengecekan role legacy `['super-admin', 'location-admin', 'operator']` dan langsung render `<livewire:dashboard.overview />`.
3. **Hapus File View Legacy:**
   * Hapus direktori `resources/views/livewire/locations/`, `resources/views/livewire/items/`, `resources/views/livewire/users/`, dan `resources/views/livewire/movements/`.
   * Hapus `resources/views/livewire/dashboard/legacy-stock-overview.blade.php`.
   * *(Opsional)* Hapus `resources/views/livewire/auth/register.blade.php` jika memang tidak akan pernah mengaktifkan registrasi mandiri.

### Tahap 3: Pembersihan Service, Enum, Model & Seeder (15 Menit)
1. **Hapus Service & Enum Legacy:**
   * `app/Services/StockMovementService.php`
   * `app/Enums/MovementType.php`
   * `app/Enums/EvidenceMediaType.php`
2. **Hapus Model Legacy:**
   * `app/Models/Location.php`
   * `app/Models/Item.php`
   * `app/Models/ItemStock.php`
   * `app/Models/StockMovement.php`
   * `app/Models/MovementEvidence.php`
3. **Bersihkan `app/Models/User.php`:**
   * Hapus method `locations()`, `stockMovements()`, `accessibleLocations()`, `accessibleLocationIds()`, dan `hasAccessToLocation()`.
   * Hapus import `Location` atau `StockMovement` jika ada.
   * Pastikan hanya relasi & scoping Tahap 2 (`eventLocationAssignments()`, `assignedEventLocations()`, `fieldMembersCreated()`, `accessibleEventLocations()`, `accessibleEventLocationIds()`, `hasAccessToEventLocation()`) yang tersisa.
4. **Hapus Seeder Legacy:**
   * `database/seeders/LegacyTahap1Seeder.php`
   * `database/seeders/LocationSeeder.php`
   * `database/seeders/ItemSeeder.php`

### Tahap 4: Pembersihan Skema Database, Migrasi & Sisa Data PostgreSQL (15 Menit)
Pilih salah satu pendekatan sesuai kebutuhan lingkungan database saat ini:

* **Opsi A — Drop Tabel via Migrasi Baru (Aman tanpa menghapus data Event Tahap 2 yang sudah ada di PostgreSQL):**
  1. Buat migrasi baru `drop_legacy_tahap1_inventory_tables.php` yang men-drop tabel secara berurutan (anak → induk) menggunakan `Schema::dropIfExists(...)`:
     `movement_evidences`, `stock_movements`, `item_stocks`, `items`, `location_user`, `locations`.
  2. Jalankan `php artisan migrate --force`.
  3. Buat seeder/pembersih satu kali (atau jalankan Tinker/artisan) untuk menghapus role legacy (`super-admin`, `location-admin`, `operator`), permission legacy (`locations.*`, `items.*`, `stocks.view`, `movements.*`), serta user legacy (`*@inventaris.test`) di `inventaris_db` agar hanya 6 role, 12 permission, dan akun Tahap 2 yang tersisa.
  4. *(Catatan)* Jangan hapus 7 file migrasi Tahap 1 jika memakai histori migrasi berurutan tanpa `migrate:fresh`, **atau** bila ingin folder `database/migrations/` bersih total, lanjutkan dengan Opsi B.

* **Opsi B — Reset Bersih Skema Migrasi (Direkomendasikan jika data `inventaris_db` masih data demo/seeder):**
  1. Hapus 7 file migrasi Tahap 1 (`2026_12_12_230200` s.d. `2026_12_12_235000`).
  2. Jalankan `php artisan migrate:fresh --seed --force` pada PostgreSQL `inventaris_db`.
  3. Verifikasi tabel aktif hanya 13 tabel (tabel sistem Laravel + tabel Spatie + 9 tabel event Tahap 2) dan data ter-seed bersih (`roles=6`, `permissions=12`, `users=7`, `events=1`, `event_locations=2`).

* **Pembersihan Berkas Lokal Tambahan:**
  * Hapus `database/database.sqlite` bila tidak dipakai (catat: `phpunit.xml` memakai `:memory:`, bukan file ini).
  * Hapus direktori `storage/app/public/evidences` jika ada sisa file upload uji coba Tahap 1 (pertahankan `event-attendances` dan `event-activities`).

### Tahap 5: Pembersihan Test Legacy & Audit Referensi Silang (10 Menit)
1. **Hapus 4 File Feature Test Legacy:**
   * `tests/Feature/InventorySchemaTest.php`
   * `tests/Feature/MasterDataManagementTest.php`
   * `tests/Feature/StockMovementTransactionTest.php`
   * `tests/Feature/MovementHistoryAuditTest.php`
2. **Audit Pencarian Teks Global:**
   * Cari seluruh kata kunci legacy (`StockMovement`, `MovementEvidence`, `ItemStock`, `MovementType`, `EvidenceMediaType`, `LegacyTahap1Seeder`, `LocationSeeder`, `ItemSeeder`, `legacy-stock-overview`, `super-admin`, `location-admin`, `locations.index`, `items.index`, `movements.index`, `movements.create`, `route('users.index')`) di folder `app/`, `config/`, `database/`, `resources/`, `routes/`, dan `tests/`.
   * Pastikan tidak ada satupun referensi tersisa di kode aktif (kecuali uji penolakan `/auth/super-admin` pada `RoleAuthPortalTest.php` jika masih ingin dipertahankan sebagai *negative test*).

### Tahap 6: Verifikasi Akhir Pasca-Pembersihan (10 Menit)
1. Bersihkan cache Laravel (`php artisan optimize:clear`).
2. Jalankan `npm run build` dan pastikan aset Vite terkompilasi tanpa error.
3. Jalankan `php artisan migrate:status` pada PostgreSQL `inventaris_db`.
4. Jalankan `php artisan test` dan pastikan **100% seluruh test yang tersisa lulus** tanpa error atau warning rute hilang.
5. Catat hasil pembersihan dalam dokumen riwayat pengerjaan (misal `Riwayat Pembersihan Tahap 1.md`) dan perbarui `Rencana Kerja Tahap 2.md` bila diperlukan.
