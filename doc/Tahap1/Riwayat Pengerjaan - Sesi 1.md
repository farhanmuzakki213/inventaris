# Riwayat Pengerjaan – Hari 1, Sesi 1: Setup Proyek & Database

**Tanggal Pengerjaan:** 12 Desember 2026  
**Referensi:** [PRD Inventaris.md](./PRD%20Inventaris.md) | [Sesi 1 - Setup Proyek & Database.md](./Sesi%201%20-%20Setup%20Proyek%20%26%20Database.md)  
**Status:** Selesai & Terverifikasi  
**Sesi Berikutnya:** [Sesi 2 - Skema Inventaris & Master Data.md](./Sesi%202%20-%20Skema%20Inventaris%20%26%20Master%20Data.md)

---

## 1. Ringkasan Eksekusi

Sesi 1 berfokus pada pembangunan fondasi proyek TALL Stack, integrasi database PostgreSQL, penyesuaian skema pengguna (`is_active`) beserta validasi loginnya, serta konfigurasi RBAC menggunakan `spatie/laravel-permission` lengkap dengan *seeder* peran, *permission*, akun uji coba, dan pengujian otomatis.

---

## 2. Environment & Versi Paket Terpasang

### 2.1 Environment Lokal
* **PHP:** `8.2.12` (`C:\xampp\php\php.exe`)
  * Ekstensi aktif terverifikasi: `pdo_pgsql`, `pgsql`, `mbstring`, `openssl`, `fileinfo`, `gd`, `ctype`, `xml`, `curl`, `zip`, `bcmath`, `intl`.
  * Konfigurasi `C:\xampp\php\php.ini`: `upload_max_filesize = 40M`, `post_max_size = 40M` (mendukung kebutuhan unggah foto maks. 5 MB dan video maks. 30 MB).
* **Composer:** `2.7.7`
* **Node.js & npm:** Node `v22.11.0`, npm `11.13.0`
* **PostgreSQL:** Server berjalan pada `127.0.0.1:5434` dengan database `inventaris_db` (konfigurasi kredensial disimpan di `.env`).

### 2.2 Versi Paket Utama
* **Starter Kit:** `laravel/livewire-starter-kit` (`v1.0.1`)
* **Backend Framework:** `laravel/framework` (`v12.77.0`)
* **TALL Stack Packages:** `livewire/livewire` (`v4.4.12`), `livewire/flux` (`v2.22.0`), `livewire/volt` (`v1.11.2`)
* **RBAC:** `spatie/laravel-permission` (`6.25.0`, constraint `^6.25` menyesuaikan PHP `^8.2`)
* **Frontend Tooling:** Vite (`v6.1.1`), Tailwind CSS (`^4.0.7`), `@tailwindcss/vite` (`^4.0.7`), `axios` (`^1.7.4`)

---

## 3. Rincian Perubahan & File Terkait

### 3.1 Konfigurasi Aplikasi, Database & Storage
* **[.env](../.env) & [.env.example](../.env.example):**
  * Mengatur `APP_NAME="Sistem Inventaris Multi-Lokasi"`, `APP_TIMEZONE=Asia/Jakarta`, `APP_LOCALE=id`, `APP_FAKER_LOCALE=id_ID`.
  * Mengubah koneksi utama dari `sqlite` ke `pgsql` (`DB_HOST=127.0.0.1`, `DB_PORT=5434`, `DB_DATABASE=inventaris_db`, `DB_USERNAME=postgres`).
  * Mengubah `FILESYSTEM_DISK=public`.
* **[config/app.php](../config/app.php):**
  * Mengubah `'timezone' => 'UTC'` menjadi `'timezone' => env('APP_TIMEZONE', 'UTC')` agar mengikuti pengaturan `.env`.
* **Storage Symlink:**
  * Menjalankan `php artisan storage:link` sehingga `public/storage` terhubung ke `storage/app/public`.
* **[config/livewire.php](../config/livewire.php):**
  * Mempublikasikan konfigurasi Livewire.
  * Menyesuaikan `component_namespaces.layouts` ke `resource_path('views/components/layouts')` dan `component_layout` ke `'components.layouts.app'`.
  * Mengatur `temporary_file_upload.disk` default ke `'local'` (privat sebelum dipindah permanen), `temporary_file_upload.rules` ke `['required', 'file', 'max:30720', 'mimes:jpg,jpeg,png,webp,mp4,mov,webm']`, dan menambahkan `'webm'` ke `preview_mimes`.

### 3.2 Autentikasi & Skema `users`
* **[database/migrations/0001_01_01_000000_create_users_table.php](../database/migrations/0001_01_01_000000_create_users_table.php):**
  * Menambahkan kolom `$table->boolean('is_active')->default(true);` pada tabel `users`.
* **[app/Models/User.php](../app/Models/User.php):**
  * Menambahkan trait `Spatie\Permission\Traits\HasRoles`.
  * Menambahkan `'is_active'` ke `$fillable` dan `'is_active' => 'boolean'` ke `casts()`.
  * Menambahkan `scopeActive(Builder $query): Builder`.
* **[database/factories/UserFactory.php](../database/factories/UserFactory.php):**
  * Menambahkan nilai default `'is_active' => true` dan state helper `inactive()`.
* **[resources/views/livewire/auth/login.blade.php](../resources/views/livewire/auth/login.blade.php):**
  * Menambahkan pengecekan status aktif setelah kredensial valid; jika `is_active` bernilai `false`, sistem langsung memanggil `Auth::logout()`, mencatat *rate limiter*, dan melempar `ValidationException` pada `email` (`Akun Anda sedang dinonaktifkan. Silakan hubungi administrator.`).

### 3.3 RBAC (`spatie/laravel-permission`)
* **[config/permission.php](../config/permission.php) & [database/migrations/2026_12_12_223655_create_permission_tables.php](../database/migrations/2026_12_12_223655_create_permission_tables.php):**
  * Dipublikasikan dari `Spatie\Permission\PermissionServiceProvider`.
* **[bootstrap/app.php](../bootstrap/app.php):**
  * Mendaftarkan alias middleware `role`, `permission`, dan `role_or_permission` menggunakan kelas middleware Spatie (`RoleMiddleware`, `PermissionMiddleware`, `RoleOrPermissionMiddleware`).

### 3.4 Seeder Peran, Permission & Pengguna Uji Coba
* **[database/seeders/RolePermissionSeeder.php](../database/seeders/RolePermissionSeeder.php):**
  * Bersifat idempoten (`firstOrCreate` + `syncPermissions` + `forgetCachedPermissions()`).
  * Membuat 11 *permission* dan 3 *role* utama (`guard_name = 'web'`).
* **[database/seeders/UserSeeder.php](../database/seeders/UserSeeder.php) & [database/seeders/DatabaseSeeder.php](../database/seeders/DatabaseSeeder.php):**
  * Bersifat idempoten (`updateOrCreate` berdasarkan `email` + `syncRoles()`).

### 3.5 Pengujian Otomatis
* **[tests/Feature/Auth/AuthenticationTest.php](../tests/Feature/Auth/AuthenticationTest.php):**
  * Menambahkan `test_inactive_users_can_not_authenticate_using_the_login_screen`.
* **[tests/Feature/RbacSetupTest.php](../tests/Feature/RbacSetupTest.php):**
  * Menguji idempotensi `DatabaseSeeder`, jumlah & pemetaan role/permission/user, `User::active()`, serta proteksi rute dengan middleware `permission` dan `role`.

---

## 4. Referensi Matriks RBAC & Akun Uji Coba

### 4.1 Pemetaan Role & Permission Awal
| Role | Permissions yang Dimiliki |
| :--- | :--- |
| `super-admin` | `locations.view`, `locations.manage`, `items.view`, `items.manage`, `users.view`, `users.manage`, `stocks.view`, `movements.view`, `movements.create`, `movements.adjust`, `movements.verify` |
| `location-admin` | `locations.view`, `items.view`, `stocks.view`, `movements.view`, `movements.adjust`, `movements.verify` |
| `operator` | `locations.view`, `items.view`, `stocks.view`, `movements.view`, `movements.create` |

### 4.2 Akun Uji Coba (`UserSeeder`)
Semua akun uji coba menggunakan password development: `password`

| Nama | Email | Role | Status (`is_active`) |
| :--- | :--- | :--- | :--- |
| Super Admin | `superadmin@inventaris.test` | `super-admin` | `true` (Aktif) |
| Admin Lokasi | `pic@inventaris.test` | `location-admin` | `true` (Aktif) |
| Operator Lapangan | `operator@inventaris.test` | `operator` | `true` (Aktif) |
| Akun Nonaktif | `inactive@inventaris.test` | `operator` | `false` (Nonaktif) |

---

## 5. Hasil Verifikasi Akhir Sesi 1

1. **Build Aset Frontend (`npm run build`):** Sukses menghasilkan bundle Vite (`public/build/manifest.json`).
2. **Migrasi & Seeding PostgreSQL (`php artisan migrate:fresh --seed --force`):**
   * 4 file migrasi berstatus `Ran`:
     * `0001_01_01_000000_create_users_table`
     * `0001_01_01_000001_create_cache_table`
     * `0001_01_01_000002_create_jobs_table`
     * `2026_12_12_223655_create_permission_tables`
   * Hasil seeding di PostgreSQL (`inventaris_db`): `users=4`, `roles=3`, `permissions=11`.
3. **Suite Pengujian (`php artisan test`):**
   * Seluruh **30 test lulus (94 assertions)** pada environment testing `phpunit.xml` (SQLite `:memory:`).

---

## 6. Catatan Teknis untuk Pengembangan Selanjutnya (Sesi 2+)

1. **Konvensi Layout Livewire v4 vs Starter Kit:** Starter kit menaruh layout di `resources/views/components/layouts/app.blade.php`, sedangkan default Livewire v4 memakai `layouts::app` (`resources/views/layouts`). Penyesuaian di `config/livewire.php` sudah memastikan komponen Volt/Livewire memakai `components.layouts.app`—tetap gunakan konvensi ini saat membuat halaman CRUD baru di Sesi 2 & 3.
2. **File Sementara Upload:** `temporary_file_upload.disk` memakai `local` agar file yang belum selesai disubmit tidak langsung berada di direktori publik; saat menyimpan bukti transaksi permanen di Sesi 3, pindahkan/simpan ke disk `public` (`storage/app/public`).
3. **Location Scoping (`location_user`):** Pada Sesi 1 baru disiapkan RBAC berbasis peran & *permission*; pembatasan data berdasarkan penugasan `location_id` akan diterapkan di Sesi 2 setelah tabel `locations` dan `location_user` dibuat.
4. **Sisa File `database/database.sqlite`:** Saat inisialisasi awal starter kit sempat membuat file SQLite bawaan sebelum `.env` diarahkan ke PostgreSQL. Aplikasi berjalan menggunakan PostgreSQL `inventaris_db`, sedangkan PHPUnit tetap menggunakan SQLite `:memory:` sesuai `phpunit.xml`.
