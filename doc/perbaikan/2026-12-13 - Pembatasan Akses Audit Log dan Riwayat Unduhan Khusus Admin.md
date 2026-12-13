# Riwayat Perbaikan: Pembatasan Akses Audit Log & Riwayat Unduhan Khusus Admin

**Tanggal Perbaikan:** 13 Desember 2026  
**Status:** Selesai & Terverifikasi  

---

## 1. Latar Belakang Perbaikan

1. **Riwayat Aktivitas & Revisi (Audit Log)** pada halaman detail kegiatan, pemeriksaan pengawas, dan modal bukti monitoring sebelumnya masih dapat dilihat oleh role non-admin (`koordinator`, `pengawas`, `inspektorat`, `pimpinan-bkn`, `ppk`).
2. **Riwayat Unduhan Bukti Terbaru** pada halaman `/monitoring` sebelumnya masih diambil dan ditampilkan kepada seluruh role monitoring (`inspektorat`, `pimpinan-bkn`, `ppk`, `administrator`).

Perbaikan membatasi visibilitas dan pemuatan data kedua riwayat audit tersebut **hanya untuk role `administrator`**, sementara pencatatan log ke database (`activity_review_logs` dan `monitoring_download_logs`) tetap berjalan otomatis untuk seluruh aktivitas dan unduhan.

---

## 2. Rincian Perubahan

### 2.1 Pembatasan Riwayat Aktivitas & Revisi (Audit Log) Khusus Admin
* **[resources/views/livewire/activities/show.blade.php](../../resources/views/livewire/activities/show.blade.php):**
  * Menambahkan flag `$canViewAuditLog = (bool) $user?->hasRole('administrator')`.
  * Relasi `auditLogs.actor.roles` hanya di-eager-load jika `$canViewAuditLog` bernilai `true`.
  * Komponen `<x-activity-audit-timeline>` hanya dirender untuk `administrator` (catatan revisi aktif `$activityModel->review_notes` saat status `needs_revision` tetap ditampilkan kepada Koordinator agar perbaikan dapat dilakukan).
* **[resources/views/livewire/reviews/show.blade.php](../../resources/views/livewire/reviews/show.blade.php):**
  * Membatasi eager-load `auditLogs.actor.roles` serta rendering `<x-activity-audit-timeline>` hanya untuk `administrator`.
* **[resources/views/livewire/monitoring/index.blade.php](../../resources/views/livewire/monitoring/index.blade.php):**
  * Menambahkan flag `$canViewAdminAuditLogs = (bool) $user?->hasRole('administrator')`.
  * Pada modal **Detail Bukti Kegiatan**, relasi `auditLogs.actor.roles` hanya dimuat dan `<x-activity-audit-timeline>` hanya ditampilkan bagi `administrator`.

### 2.2 Pembatasan Riwayat Unduhan Bukti Terbaru Khusus Admin
* **[app/Services/MonitoringService.php](../../app/Services/MonitoringService.php):**
  * Pada `buildMonitoringOverview()`, kueri `MonitoringDownloadLog` untuk `recentDownloadLogs` hanya dijalankan jika `$actor->hasRole('administrator')`; selain itu mengembalikan koleksi kosong (`collect()`).
* **[resources/views/livewire/monitoring/index.blade.php](../../resources/views/livewire/monitoring/index.blade.php):**
  * Membungkus panel **Riwayat Unduhan Bukti Terbaru** dengan `@if ($canViewAdminAuditLogs)` sehingga tidak tampil bagi `pimpinan-bkn`, `inspektorat`, maupun `ppk`.

### 2.3 Pembaruan Pengujian & Panduan
* **[tests/Feature/ActivityAuditLogTest.php](../../tests/Feature/ActivityAuditLogTest.php):**
  * Memverifikasi role `koordinator`, `pengawas`, `inspektorat`, dan `pimpinan-bkn` tidak melihat timeline audit aktivitas maupun panel riwayat unduhan, sedangkan `administrator` dapat melihat keduanya secara penuh.
* **[tests/Feature/MonitoringMapAndAggregateArchiveTest.php](../../tests/Feature/MonitoringMapAndAggregateArchiveTest.php):**
  * Memastikan log `location_zip` dan `event_zip` tersimpan di database, tersembunyi dari `ppk`, dan tampil pada `/monitoring` ketika diakses `administrator`.
* **[doc/Panduan Testing Manual.md](../Panduan%20Testing%20Manual.md):**
  * Menyesuaikan langkah uji manual poin 4 dan 6 agar pengecekan timeline audit dan riwayat unduhan dilakukan menggunakan akun `admin@event.test`.

---

## 3. Hasil Verifikasi

1. **`php artisan view:cache`:** Berhasil mengompilasi ulang seluruh template Blade tanpa error.
2. **`php artisan test`:** Seluruh **51 test lulus (573 assertions)** dalam 48.16s.
