# Riwayat Perbaikan: Akses View-Only Absensi Harian & Kegiatan untuk Pimpinan BKN, Inspektorat, dan PPK

**Tanggal Perbaikan:** 13 Desember 2026  
**Status:** Selesai & Terverifikasi  

---

## 1. Latar Belakang Perbaikan

Sebelumnya, role `pimpinan-bkn`, `inspektorat`, dan `ppk` hanya memiliki permission `monitoring.view` dan `monitoring.download` sehingga tidak dapat membuka halaman **Absensi Harian** (`/attendances`) serta halaman **Kegiatan & Dokumentasi** (`/activities` dan `/activities/{activity}`).

Perbaikan ini memberikan akses **view-only (hanya baca)** kedua modul tersebut bagi role `pimpinan-bkn`, `inspektorat`, dan `ppk`, tanpa memberikan izin membuat, mengubah, mengunggah bukti, mengajukan kegiatan, ataupun memeriksa/ACC.

---

## 2. Rincian Perubahan

### 2.1 Penambahan Permission View-Only pada RBAC
* **[database/seeders/RolePermissionSeeder.php](../../database/seeders/RolePermissionSeeder.php):**
  * Menambahkan permission `attendances.view` dan `activities.view` ke role `pimpinan-bkn`, `inspektorat`, dan `ppk` (permission tulis seperti `attendances.create`, `activities.create`, `activities.submit`, `activities.review`, dan `field-members.manage` tetap tidak diberikan).
  * Menu sidebar ([sidebar.blade.php](../../resources/views/components/layouts/app/sidebar.blade.php)) dan tombol cepat dashboard ([overview.blade.php](../../resources/views/livewire/dashboard/overview.blade.php)) otomatis menampilkan tautan ke `/attendances` dan `/activities` untuk ketiga role tersebut.

### 2.2 Penguatan Guard View-Only pada Halaman Kegiatan & Dokumentasi
* **[resources/views/livewire/activities/index.blade.php](../../resources/views/livewire/activities/index.blade.php):**
  * Menampilkan label tombol **Lihat Detail** (alih-alih *Kelola / Detail*) bagi pengguna yang tidak memiliki izin `activities.create`.
  * Tombol dan modal **Buat Kegiatan Baru** tetap tersembunyi di balik `@can('activities.create')` dan dilindungi `abort_unless(..., 403)`.
* **[resources/views/livewire/activities/show.blade.php](../../resources/views/livewire/activities/show.blade.php):**
  * Menambahkan guard eksplisit `abort_unless($this->canEditActivity() && Auth::user()?->can('activities.submit'), 403);` pada aksi `submitForReview()`.
  * Membungkus `<flux:modal wire:model="showItemModal">` di dalam `@if ($canEdit)` sehingga modal dokumentasi item tidak dirender bagi role view-only (`pimpinan-bkn`, `inspektorat`, `ppk`, `pengawas`, `administrator`).
  * Komponen audit log `<x-activity-audit-timeline>` tetap hanya ditampilkan bagi `administrator`.
* **[resources/views/livewire/attendances/index.blade.php](../../resources/views/livewire/attendances/index.blade.php):**
  * Memanfaatkan mekanisme existing `@can('attendances.create')` dan `abort_unless($user?->can('attendances.create'), 403)` sehingga form **Catat Absensi Harian** tersembunyi dan endpoint `submit()` menolak `403`, sementara tabel daftar absensi, filter, peta GPS, dan lightbox foto dapat diakses read-only.

### 2.3 Pengujian Otomatis
* **[tests/Feature/RbacSetupTest.php](../../tests/Feature/RbacSetupTest.php):**
  * Memverifikasi `pimpinan-bkn`, `inspektorat`, dan `ppk` memiliki `attendances.view` & `activities.view` namun tidak memiliki `attendances.create`, `activities.create`, `activities.submit`, maupun `activities.review`.
* **[tests/Feature/ExecutiveViewOnlyAccessTest.php](../../tests/Feature/ExecutiveViewOnlyAccessTest.php):**
  * Menguji ketiga role (`pimpinan@event.test`, `inspektorat@event.test`, `ppk@event.test`) terhadap `/attendances`, `/activities`, dan `/activities/{activity}`: memastikan seluruh konten read-only tampil, seluruh tombol/form input tersembunyi, dan seluruh method mutasi Livewire (`submit`, `openCreateModal`, `createActivity`, `saveBeritaAcaraPdf`, `openItemModal`, `saveItemDocumentation`, `submitForReview`) mengembalikan `403 Forbidden`.

---

## 3. Hasil Verifikasi

1. **`php artisan db:seed --class=RolePermissionSeeder --force`:** Permission tersinkron ke PostgreSQL (`inventaris_db`) tanpa menghapus data uji yang ada.
2. **`php artisan view:cache`:** Berhasil tanpa error.
3. **`php artisan test`:** Seluruh **52 test lulus (663 assertions)** dalam 47.19s.
