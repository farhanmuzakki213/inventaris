# Riwayat Pengerjaan – Tahap 2, Sesi 1: Fondasi Auth Multi-URL & RBAC 6 Role

**Tanggal Pengerjaan:** 13 Desember 2026  
**Referensi:** [PRD Inventaris lanjutan.md](./PRD%20Inventaris%20lanjutan.md) | [Rencana Kerja Tahap 2.md](./Rencana%20Kerja%20Tahap%202.md) | [Sesi 1 - Fondasi Auth Multi-URL & RBAC 6 Role.md](./Sesi%201%20-%20Fondasi%20Auth%20Multi-URL%20%26%20RBAC%206%20Role.md)  
**Status:** Selesai & Terverifikasi  

---

## 1. Ringkasan Eksekusi

Sesi 1 Tahap 2 telah menyelesaikan pembaruan fondasi RBAC menjadi **6 role** beserta matriks **12 permission**, penyediaan **6 endpoint autentikasi terpisah** per role dengan validasi role di sisi backend, penyembunyian menu modul stok Tahap 1 dari navigasi utama dan dashboard role Tahap 2, serta penambahan feature test komprehensif tanpa merusak suite pengujian Tahap 1.

---

## 2. Rincian Perubahan & File Terkait

### 2.1 Konfigurasi Portal & RBAC 6 Role
* **[config/auth_portals.php](../../config/auth_portals.php):**
  * Pemetaan terpusat 6 portal login (`admin`, `pimpinan-bkn`, `inspektorat`, `ppk`, `pengawas`, `koordinator`) ke role masing-masing (`administrator`, `pimpinan-bkn`, `inspektorat`, `ppk`, `pengawas`, `koordinator`), judul, subjudul, badge, dan deskripsi.
* **[database/seeders/RolePermissionSeeder.php](../../database/seeders/RolePermissionSeeder.php):**
  * Mendefinisikan 12 permission Tahap 2 (`events.manage`, `users.view`, `users.manage`, `field-members.manage`, `attendances.view`, `attendances.create`, `activities.view`, `activities.create`, `activities.submit`, `activities.review`, `monitoring.view`, `monitoring.download`) dan memetakannya secara idempoten ke 6 role.
* **[database/seeders/UserSeeder.php](../../database/seeders/UserSeeder.php) & [database/seeders/DatabaseSeeder.php](../../database/seeders/DatabaseSeeder.php):**
  * Membuat akun uji coba idempoten (password: `password`) untuk seluruh 6 role + 1 akun nonaktif:
    * `admin@event.test` (`administrator`)
    * `pimpinan@event.test` (`pimpinan-bkn`)
    * `inspektorat@event.test` (`inspektorat`)
    * `ppk@event.test` (`ppk`)
    * `pengawas@event.test` (`pengawas`)
    * `koordinator@event.test` (`koordinator`)
    * `inactive.event@event.test` (`koordinator`, `is_active = false`)
* **[database/seeders/LegacyTahap1Seeder.php](../../database/seeders/LegacyTahap1Seeder.php):**
  * Menyimpan seeder data uji Tahap 1 secara terpisah agar seluruh test stok Tahap 1 (`InventorySchemaTest`, `MasterDataManagementTest`, `StockMovementTransactionTest`, `MovementHistoryAuditTest`) tetap lulus.

### 2.2 URL Autentikasi Terpisah per Role
* **[routes/auth.php](../../routes/auth.php):**
  * Mengubah `/login` (`route('login')`) menjadi halaman **Pilih Portal Login** yang menampilkan kartu tautan ke seluruh 6 endpoint `/auth/{portal}`.
  * Menambahkan rute `GET /auth/{portal}` (`auth.portal.login`) yang dibatasi hanya untuk 6 slug portal terdaftar.
  * Menonaktifkan rute registrasi publik `/register` karena manajemen akun dilakukan oleh Administrator.
* **[resources/views/livewire/auth/login.blade.php](../../resources/views/livewire/auth/login.blade.php):**
  * Halaman pemilih portal menuju 6 URL autentikasi.
* **[resources/views/livewire/auth/portal-login.blade.php](../../resources/views/livewire/auth/portal-login.blade.php):**
  * Komponen Livewire Volt login per portal yang memvalidasi kredensial, *rate limiter*, status `is_active`, dan **kecocokan role akun terhadap portal yang diakses** (`$user->hasRole($this->expectedRole)`), serta menyimpan `auth_portal` ke session.
* **[app/Livewire/Actions/Logout.php](../../app/Livewire/Actions/Logout.php) & [resources/views/welcome.blade.php](../../resources/views/welcome.blade.php):**
  * Mengarahkan ulang pengguna yang logout kembali ke `/auth/{portal}` asalnya (atau `/` bila tidak memiliki sesi portal), serta memperbarui landing page `/` dengan kartu tautan 6 portal.

### 2.3 Navigasi & Dashboard Awal Tahap 2
* **[resources/views/components/app-logo.blade.php](../../resources/views/components/app-logo.blade.php) & [resources/views/components/layouts/app/sidebar.blade.php](../../resources/views/components/layouts/app/sidebar.blade.php):**
  * Mengganti label aplikasi menjadi `Monitoring Event`, menyembunyikan menu stok Tahap 1, dan menyiapkan menu navigasi Tahap 2 berbasis `@can(...)` (`Manajemen Event`, `Pengguna & Role`, `Anggota Lapangan`, `Absensi Harian`, `Kegiatan & Dokumentasi`, `Pemeriksaan Pengawas`, `Monitoring & Unduhan`) serta menampilkan role aktif pada menu profil.
* **[resources/views/livewire/dashboard/overview.blade.php](../../resources/views/livewire/dashboard/overview.blade.php), [resources/views/livewire/dashboard/legacy-stock-overview.blade.php](../../resources/views/livewire/dashboard/legacy-stock-overview.blade.php), & [resources/views/dashboard.blade.php](../../resources/views/dashboard.blade.php):**
  * Menyajikan dashboard orientasi peran Tahap 2 (alur kerja & daftar permission aktif) untuk 6 role, sambil mempertahankan `legacy-stock-overview` khusus bagi akun role legacy Tahap 1.

### 2.4 Pengujian Otomatis
* **[tests/Feature/RbacSetupTest.php](../../tests/Feature/RbacSetupTest.php):** Menguji idempotensi `DatabaseSeeder` (6 role, 12 permission, 7 user) dan proteksi middleware Spatie.
* **[tests/Feature/RoleAuthPortalTest.php](../../tests/Feature/RoleAuthPortalTest.php):** Menguji akses & login seluruh 6 URL portal, verifikasi menu dashboard & tersembunyinya menu Tahap 1, penolakan login lintas portal, penolakan akun nonaktif, portal tidak dikenal (`404`), dan redirect logout ke portal asal.
* **[tests/Feature/Auth/AuthenticationTest.php](../../tests/Feature/Auth/AuthenticationTest.php) & [tests/Feature/Auth/RegistrationTest.php](../../tests/Feature/Auth/RegistrationTest.php):** Disesuaikan dengan alur portal selector `/login`, komponen `auth.portal-login`, dan penonaktifan rute `/register`.

---

## 3. Hasil Verifikasi Akhir Sesi 1

1. **Build Frontend (`npm run build`):** Sukses menghasilkan bundle Vite (`public/build/manifest.json`) dalam 1.75s.
2. **Seeding PostgreSQL (`php artisan db:seed --force`):** `RolePermissionSeeder` dan `UserSeeder` selesai sukses pada `inventaris_db` (`127.0.0.1:5434`).
3. **Suite Pengujian (`php artisan test`):** Seluruh **51 test lulus (423 assertions)** pada `phpunit.xml` (SQLite `:memory:`), mencakup seluruh suite Tahap 2 Sesi 1 dan test stok Tahap 1.
