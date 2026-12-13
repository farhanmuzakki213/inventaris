# Rencana Kerja Detail – Tahap 2, Sesi 1: Fondasi Auth Multi-URL & RBAC 6 Role

**Referensi:** [PRD Inventaris lanjutan.md](./PRD%20Inventaris%20lanjutan.md) | [Rencana Kerja Tahap 2.md](./Rencana%20Kerja%20Tahap%202.md)  
**Target Waktu:** Hari 1, Jam 1–4 (4 Jam Efektif)  
**Tujuan Sesi 1:** Menyiapkan fondasi otorisasi 6 role sesuai PRD Tahap 2, menyediakan URL autentikasi terpisah per role dengan validasi role di sisi backend, menyembunyikan menu modul stok Tahap 1 dari navigasi utama, serta memastikan seluruh alur auth & RBAC terverifikasi oleh feature test.

---

## Tahap 0: Audit Codebase Tahap 1 & Konfigurasi Awal (Estimasi: 20 Menit)

1. **Audit File Auth & RBAC Existing:**
   * [routes/auth.php](../../routes/auth.php) & [routes/web.php](../../routes/web.php)
   * [resources/views/livewire/auth/login.blade.php](../../resources/views/livewire/auth/login.blade.php)
   * [database/seeders/RolePermissionSeeder.php](../../database/seeders/RolePermissionSeeder.php) & [database/seeders/UserSeeder.php](../../database/seeders/UserSeeder.php)
   * [resources/views/components/layouts/app/sidebar.blade.php](../../resources/views/components/layouts/app/sidebar.blade.php)
2. **Pemetaan Kompatibilitas:**
   * Pastikan konfigurasi PostgreSQL (`127.0.0.1:5434`, `inventaris_db`) dan `phpunit.xml` (SQLite `:memory:`) tetap berjalan normal sebelum melakukan perubahan.

---

## Tahap 1: Matriks RBAC 6 Role & Seeder Uji Coba (Estimasi: 60 Menit)

Mengacu pada **PRD Tahap 2 Bagian 2**:

1. **Definisi 6 Role (`guard_name = 'web'`):**
   * `administrator`
   * `pimpinan-bkn`
   * `inspektorat`
   * `ppk`
   * `pengawas`
   * `koordinator`

2. **Definisi Matriks Permission Tahap 2:**
   * **Manajemen Master & User (`administrator`):**
     * `events.manage` (kelola event, titik lokasi, penugasan, item per titik lokasi)
     * `users.view`, `users.manage` (kelola user & role)
   * **Operasional Lapangan (`koordinator`, `pengawas`):**
     * `field-members.manage` (`koordinator`)
     * `attendances.view` (`koordinator`, `pengawas`, `administrator`)
     * `attendances.create` (`koordinator`, `pengawas`)
     * `activities.view` (`koordinator`, `pengawas`, `administrator`)
     * `activities.create` (`koordinator`)
     * `activities.submit` (`koordinator`)
     * `activities.review` (`pengawas`)
   * **Monitoring & Unduhan (`pimpinan-bkn`, `inspektorat`, `ppk`, `administrator`):**
     * `monitoring.view`
     * `monitoring.download`

3. **Pembaruan Seeder:**
   * **`database/seeders/RolePermissionSeeder.php`:**
     * Tetap bersifat idempoten (`firstOrCreate` + `syncPermissions` + `forgetCachedPermissions()`).
     * Bersihkan atau pertahankan permission Tahap 1 hanya jika masih dibutuhkan oleh test lama, namun pastikan 6 role baru memiliki matriks permission yang bersih dan tegas.
   * **`database/seeders/UserSeeder.php`:**
     * Buat/update akun uji coba idempoten (`updateOrCreate` by `email` + `syncRoles()`) dengan password development `password`:
       * `admin@event.test` → `administrator` (`is_active = true`)
       * `pimpinan@event.test` → `pimpinan-bkn` (`is_active = true`)
       * `inspektorat@event.test` → `inspektorat` (`is_active = true`)
       * `ppk@event.test` → `ppk` (`is_active = true`)
       * `pengawas@event.test` → `pengawas` (`is_active = true`)
       * `koordinator@event.test` → `koordinator` (`is_active = true`)
       * `inactive.event@event.test` → `koordinator` (`is_active = false`)

---

## Tahap 2: URL Autentikasi Terpisah per Role (Estimasi: 90 Menit)

Mengacu pada **PRD Tahap 2 Bagian 2**: *"Setiap role memiliki endpoint/URL autentikasi tersendiri... Akses tetap divalidasi di sisi backend berdasarkan role akun yang terautentikasi."*

1. **Mapping Konfigurasi Portal Role:**
   * Buat struktur mapping terpusat (misalnya di `config/auth_portals.php` atau helper/enum `AuthPortal`):
     * `admin` → role `administrator`, judul `"Portal Login Administrator"`
     * `pimpinan-bkn` → role `pimpinan-bkn`, judul `"Portal Login Pimpinan BKN"`
     * `inspektorat` → role `inspektorat`, judul `"Portal Login Inspektorat"`
     * `ppk` → role `ppk`, judul `"Portal Login PPK"`
     * `pengawas` → role `pengawas`, judul `"Portal Login Pengawas"`
     * `koordinator` → role `koordinator`, judul `"Portal Login Koordinator"`

2. **Routing Auth Multi-URL (`routes/auth.php`):**
   * Di dalam middleware `guest`:
     * Tambahkan rute `GET /auth/{portal}` (dibatasi `whereIn('portal', ['admin', 'pimpinan-bkn', 'inspektorat', 'ppk', 'pengawas', 'koordinator'])`) yang mengarah ke komponen Volt `auth.role-login` (atau `auth.login` dengan parameter `portal`), dengan nama rute `auth.portal.login`.
     * Pertahankan `/login` (`route('login')`) sebagai halaman **Pilih Portal Login** (menampilkan 6 kartu tautan menuju `/auth/admin`, `/auth/pimpinan-bkn`, dst.) agar middleware `auth` Laravel tetap memiliki fallback `route('login')` yang valid.
   * Nonaktifkan/hapus rute `register` publik bila pembuatan akun dikelola penuh oleh Administrator (atau biarkan terproteksi sesuai kebutuhan prototype).

3. **Validasi Backend pada Komponen Login Volt:**
   * Saat `login()` dipanggil pada `/auth/{portal}`:
     1. Validasi format `email` dan `password` + *rate limiter*.
     2. Verifikasi kredensial via `Auth::attempt(...)`.
     3. Verifikasi `Auth::user()->is_active === true`; jika `false`, langsung `Auth::logout()` + `ValidationException`.
     4. **Verifikasi kecocokan role:** Cek `Auth::user()->hasRole($expectedRole)`. Jika tidak cocok, langsung `Auth::logout()`, catat *rate limiter*, dan lempar `ValidationException` pada `email` (`Akun Anda tidak memiliki akses untuk portal login ini.`).
     5. Regenerasi session (`Session::regenerate()`) dan simpan portal asal di session (opsional, untuk UX logout kembali ke portal yang sama).
     6. Redirect ke dashboard/halaman awal sesuai role.

---

## Tahap 3: Penyesuaian Navigasi & Dashboard Awal (Estimasi: 40 Menit)

1. **Sidebar Navigasi (`resources/views/components/layouts/app/sidebar.blade.php`):**
   * Sesuai keputusan arsitektur, **sembunyikan** menu modul stok Tahap 1 (`Lokasi`, `Barang`, `Catat Transaksi`, `Riwayat Transaksi`) dari sidebar utama.
   * Siapkan kerangka menu Tahap 2 dengan `@can(...)` (placeholder rute akan diaktifkan bertahap di Sesi 2–4, atau arahkan ke dashboard sementara):
     * **Dashboard** (`dashboard`)
     * **Manajemen Event** (`@can('events.manage')`)
     * **Pengguna & Role** (`@can('users.manage')`)
     * **Anggota Lapangan** (`@can('field-members.manage')`)
     * **Absensi Harian** (`@can('attendances.view')`)
     * **Kegiatan & Dokumentasi** (`@can('activities.view')`)
     * **Pemeriksaan Pengawas** (`@can('activities.review')`)
     * **Monitoring & Unduhan** (`@can('monitoring.view')`)
2. **Dashboard Awal (`resources/views/livewire/dashboard/overview.blade.php`):**
   * Tampilkan ringkasan selamat datang sesuai **role aktif pengguna** dan petunjuk langkah kerja sesuai peran (Admin / Koordinator / Pengawas / Pimpinan BKN / Inspektorat / PPK).

---

## Tahap 4: Pengujian Otomatis & Verifikasi Sesi 1 (Estimasi: 30 Menit)

1. **Feature Test Baru (`tests/Feature/RoleAuthPortalTest.php`):**
   * Menguji halaman `/login` menampilkan tautan ke 6 portal auth.
   * Menguji masing-masing dari 6 URL (`/auth/admin`, `/auth/pimpinan-bkn`, `/auth/inspektorat`, `/auth/ppk`, `/auth/pengawas`, `/auth/koordinator`) berhasil login menggunakan akun ber-role yang sesuai.
   * Menguji penolakan login lintas portal (misal `koordinator` mencoba masuk lewat `/auth/admin` atau `/auth/pengawas` → gagal terautentikasi & mendapat error validasi).
   * Menguji akun nonaktif (`is_active = false`) ditolak pada portal role yang sesuai.
   * Menguji idempotensi `RolePermissionSeeder` dan `UserSeeder` untuk 6 role.
2. **Verifikasi Akhir:**
   * Jalankan `php artisan db:seed --force` (atau `migrate:fresh --seed` bila database masih bersih untuk Tahap 2).
   * Jalankan `npm run build`.
   * Jalankan `php artisan test` dan pastikan seluruh suite lulus.
