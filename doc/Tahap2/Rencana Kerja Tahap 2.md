# Rencana Kerja Tahap 2: Sistem Monitoring Kegiatan & Dokumentasi Item Event Multi-Lokasi

**Referensi Utama:** [PRD Inventaris lanjutan.md](./PRD%20Inventaris%20lanjutan.md)  
**Basis Codebase:** Hasil Sesi 1–4 Tahap 1 (Laravel 12, Livewire 4 + Volt + Flux UI, Tailwind CSS, Alpine.js, PostgreSQL `inventaris_db`, `spatie/laravel-permission`)  
**Target Fase:** Fase 1 – Rapid Prototype (4 Sesi / 2 Hari Kerja / 16 Jam Efektif)

---

## 1. Strategi Transisi & Keputusan Arsitektur (Tahap 1 → Tahap 2)

Tahap 1 berfokus pada *stok barang* (`IN`/`OUT`), sedangkan Tahap 2 beralih ke **monitoring kegiatan event & dokumentasi item per titik lokasi**.

### 1.1 Komponen Tahap 1 yang Dipertahankan & Digunakan Ulang
* Konfigurasi Laravel + PostgreSQL (`127.0.0.1:5434`, `inventaris_db`), `FILESYSTEM_DISK=public`, `storage:link`, dan batas upload PHP (`40M`).
* Skema `users` (`is_active`), `User::scopeActive()`, dan validasi akun nonaktif saat login.
* Middleware & konfigurasi `spatie/laravel-permission` (`role`, `permission`, `role_or_permission`).
* Pola komponen Livewire Volt + Flux UI (`components.layouts.app`), pola pencarian *case-insensitive* (`LOWER(...) LIKE ?` agar kompatibel PostgreSQL & SQLite `:memory:`), pola tangkap GPS `navigator.geolocation` (Alpine.js), serta pola penyimpanan media ke disk `public`.

### 1.2 Keputusan Implementasi yang Disepakati
1. **Modul Stok Tahap 1 (`/locations`, `/items`, `/movements`):** Disembunyikan dari navigasi utama (sidebar & dashboard) agar antarmuka 6 role fokus pada alur Event Tahap 2 tanpa merusak riwayat/test Tahap 1.
2. **Format Unduhan Monitoring (Pimpinan BKN / Inspektorat / PPK):** Mendukung unduh berkas individual (Berita Acara PDF, foto, video) serta paket arsip **ZIP per kegiatan** (memanfaatkan ekstensi PHP `zip` yang sudah aktif).

---

## 2. Pembagian Rencana Kerja (4 Sesi / 2 Hari Efektif)

### Sesi 1 (Hari 1, Jam 1–4): Fondasi Auth Multi-URL & RBAC 6 Role
**Rincian:** [Sesi 1 - Fondasi Auth Multi-URL & RBAC 6 Role.md](./Sesi%201%20-%20Fondasi%20Auth%20Multi-URL%20%26%20RBAC%206%20Role.md)
* Pembaruan `RolePermissionSeeder` untuk **6 role** (`administrator`, `pimpinan-bkn`, `inspektorat`, `ppk`, `pengawas`, `koordinator`) dan matriks permission Tahap 2.
* Pembaruan `UserSeeder` dengan akun uji coba untuk seluruh 6 role + 1 akun nonaktif.
* Pembuatan endpoint login terpisah (`/auth/admin`, `/auth/pimpinan-bkn`, `/auth/inspektorat`, `/auth/ppk`, `/auth/pengawas`, `/auth/koordinator`) dengan validasi kecocokan role di backend.
* Pembaruan navigasi sidebar, redirect pasca-login/logout, dan penyesuaian halaman portal `/login`.
* Penambahan feature test otentikasi multi-URL & RBAC 6 role.

### Sesi 2 (Hari 1, Jam 5–8): Skema Database Event & Master Data Admin
**Rincian:** [Sesi 2 - Skema Event & Master Data Admin.md](./Sesi%202%20-%20Skema%20Event%20%26%20Master%20Data%20Admin.md)
* Migrasi **9 tabel domain event**: `events`, `event_locations`, `event_location_assignments`, `event_location_items`, `field_members`, `attendances`, `activities`, `activity_item_documentations`, `item_documentation_media`.
* Pembuatan enum pendukung (`AssignmentRole`, `AttendanceSubjectType`, `AttendanceStatus`, `ActivityStatus`, `DocumentationMediaType`) dan model Eloquent beserta relasi & *location scoping* untuk `koordinator` dan `pengawas`.
* Halaman CRUD Admin (Livewire Volt + Flux UI):
  * Manajemen Event (`/admin/events`).
  * Manajemen Titik Lokasi Event, Penugasan Koordinator & Pengawas, serta Daftar Item per Titik Lokasi (`/admin/events/{event}/locations`).
  * Manajemen User & Role (`/admin/users`).
* Feature test skema/relasi/unique constraint dan CRUD Admin (termasuk proteksi `403`).

### Sesi 3 (Hari 2, Jam 9–13): Absensi Harian, Kegiatan, Berita Acara PDF & Dokumentasi Item
**Rincian:** [Sesi 3 - Absensi, Kegiatan, Berita Acara PDF & Dokumentasi Item.md](./Sesi%203%20-%20Absensi%2C%20Kegiatan%2C%20Berita%20Acara%20PDF%20%26%20Dokumentasi%20Item.md)
* Pembaruan `config/livewire.php` (`temporary_file_upload.rules`) untuk mendukung unggahan **PDF** (`pdf`) selain foto (`jpg,jpeg,png,webp`) dan video (`mp4,mov,webm`).
* Halaman **Anggota Lapangan** (`/field-members`) khusus Koordinator untuk mengelola anggota tanpa akun login.
* Halaman **Absensi Harian** (`/attendances`): Koordinator menginput absensi diri sendiri & anggota lapangan (1 foto + GPS); Pengawas menginput absensi diri sendiri (1 foto + GPS) & memeriksa kehadiran titik lokasinya.
* Halaman **Kegiatan & Dokumentasi Item** (`/activities`, `/activities/{activity}`): pembuatan kegiatan, unggah **Berita Acara PDF**, dan unggah dokumentasi **seluruh item** (min. 1 foto + min. 1 video + koordinat GPS per item) dalam `DB::transaction` atomik.
* Feature test absensi, kelengkapan dokumentasi seluruh item, validasi PDF, dan penolakan pengajuan jika belum lengkap.

### Sesi 4 (Hari 2, Jam 14–16): Pemeriksaan Pengawas (ACC/Revisi) & Monitoring Pimpinan/Inspektorat/PPK
**Rincian:** [Sesi 4 - Pemeriksaan Pengawas & Monitoring Unduhan.md](./Sesi%204%20-%20Pemeriksaan%20Pengawas%20%26%20Monitoring%20Unduhan.md)
* Halaman **Pemeriksaan Pengawas** (`/reviews`, `/reviews/{activity}`): tinjau Berita Acara PDF + galeri foto/video/GPS seluruh item + ringkasan absensi; aksi **ACC** (`approved`) atau **Revisi** (`needs_revision` dengan catatan wajib).
* Alur perbaikan oleh Koordinator untuk kegiatan berstatus `needs_revision` hingga diajukan ulang (`submitted`).
* Halaman **Monitoring & Unduhan** (`/monitoring`) untuk `pimpinan-bkn`, `inspektorat`, `ppk` (serta `administrator`), terkelompok per Event & Titik Lokasi: progres absensi, progres dokumentasi item, progres berita acara & ACC, serta unduh berkas individual dan ZIP per kegiatan.
* Verifikasi akhir: migrasi PostgreSQL, seeder 6 role, `npm run build`, dan seluruh suite `php artisan test`.
