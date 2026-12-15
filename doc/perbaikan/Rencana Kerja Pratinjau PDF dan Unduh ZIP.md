# Rencana Kerja: Pratinjau PDF Berita Acara, Penghapusan Unduh PDF, dan Unduh ZIP Pengawas/Koordinator

Tanggal: 16 Desember 2026

## 1. Tujuan
1. Menambahkan fitur **pratinjau PDF (`iframe`)** dan tombol **Buka PDF di Tab Baru** pada panel *Berkas Berita Acara (PDF)* di halaman Detail Kegiatan (`resources/views/livewire/activities/show.blade.php`) agar setara dengan halaman Pemeriksaan Pengawas (`resources/views/livewire/reviews/show.blade.php`).
2. Menghapus tombol dan endpoint **Unduh PDF (Berita Acara)** di seluruh role karena berkas PDF sudah dapat dilihat langsung dan dibuka di tab baru dari halaman Detail Kegiatan maupun Pemeriksaan Pengawas.
3. Memberikan akses fitur **Unduh ZIP Kegiatan** dan **Unduh ZIP Lokasi** kepada role **Pengawas** dan **Koordinator** untuk titik lokasi yang ditugaskan kepada mereka:
   - Tombol **Unduh ZIP Lokasi** (keseluruhan lokasi tugas) di halaman Daftar Kegiatan (`resources/views/livewire/activities/index.blade.php`), khusus untuk role `pengawas` dan `koordinator`.
   - Tombol **Unduh ZIP** pada kolom **Aksi** tabel kegiatan di `resources/views/livewire/activities/index.blade.php`, khusus untuk role `pengawas` dan `koordinator`.
   - Tombol **Unduh ZIP Kegiatan** di halaman Detail Kegiatan (`resources/views/livewire/activities/show.blade.php`) juga dapat diakses oleh `pengawas` dan `koordinator` yang memiliki izin.

---

## 2. Rincian Perubahan Teknis

### Tahap A: Pratinjau PDF & Penghapusan Unduh PDF Berita Acara
1. **`resources/views/livewire/activities/show.blade.php`**
   - Hapus tombol `Unduh PDF` (`route('monitoring.download.berita-acara', $activityModel)`) dari header kanan atas.
   - Pada panel **Berkas Berita Acara (PDF)**:
     - Pertahankan badge status `PDF Tersimpan` dan informasi waktu unggah.
     - Ganti tautan teks *"Lihat / Unduh Berita Acara PDF"* dengan tombol `<flux:button>` **"Buka PDF di Tab Baru"** (`target="_blank"`).
     - Tambahkan pratinjau `<iframe src="..." class="h-[420px] w-full ...">` saat `$summary['has_pdf']` bernilai `true`.
     - Pertahankan form unggah/ganti PDF untuk `$canEdit`.

2. **`routes/web.php`**
   - Hapus route `monitoring/activities/{activity}/berita-acara` (`monitoring.download.berita-acara`).

3. **`app/Http/Controllers/MonitoringDownloadController.php`**
   - Hapus method `beritaAcara()`.

---

### Tahap B: Permission & Otorisasi Unduh ZIP untuk Pengawas & Koordinator
1. **`database/seeders/RolePermissionSeeder.php`**
   - Tambahkan permission baru `activities.download-zip`.
   - Berikan permission `activities.download-zip` kepada role `pengawas` dan `koordinator` (dan juga `administrator`, `pimpinan-bkn`, `inspektorat`, `ppk` bila perlu konsistensi, atau cek `canAny(['monitoring.download', 'activities.download-zip'])`).
   - Pastikan `pengawas` dan `koordinator` **tidak** mendapatkan `monitoring.view` maupun `monitoring.download` agar tidak membuka akses ke halaman Monitoring, ZIP Event, foto absensi terpisah, atau media item terpisah.

2. **`routes/web.php`**
   - Pindahkan route `monitoring.download.activity-zip` dan `monitoring.download.location-zip` ke middleware `permission:monitoring.download|activities.download-zip`.
   - Biarkan route `event-zip`, `archive-job`, `media`, dan `attendance-photo` tetap di bawah `permission:monitoring.download`.

3. **`app/Http/Controllers/MonitoringDownloadController.php`**
   - Pada `activityZip()` dan `locationZip()`:
     - Ubah pengecekan izin dari `$user?->can('monitoring.download')` menjadi `$user?->canAny(['monitoring.download', 'activities.download-zip'])`.
     - Jika terjadi `ValidationException` saat membuat ZIP, redirect kembali ke halaman sebelumnya (`redirect()->back()`) atau `route('activities.index')` bagi user tanpa `monitoring.view`, dan `route('monitoring.index')` bagi user dengan `monitoring.view`.

4. **`app/Services/MonitoringService.php` & `app/Services/ArchiveExportService.php`**
   - Pada `MonitoringService::createActivityZipArchive()`: ubah pengecekan izin menjadi `$actor->canAny(['monitoring.download', 'activities.download-zip'])`.
   - Pada `ArchiveExportService::requestLocationArchive()`: ubah pengecekan izin menjadi `$actor->canAny(['monitoring.download', 'activities.download-zip'])`.
   - Tetap pertahankan `$actor->hasAccessToEventLocation(...)` agar Pengawas dan Koordinator hanya bisa mengunduh ZIP lokasi/kegiatan yang memang ditugaskan kepada mereka.

---

### Tahap C: Tombol Unduh ZIP pada Halaman Kegiatan
1. **`resources/views/livewire/activities/index.blade.php`**
   - Pada `with()`:
     - Untuk setiap kegiatan di halaman saat ini, hitung status apakah kegiatan memiliki berkas yang dapat diunduh (`hasDownloadableFiles`: memiliki `berita_acara_pdf_path` atau media dokumentasi item).
     - Jika user memiliki role `pengawas` atau `koordinator`, periksa lokasi yang ditugaskan (`$assignedLoc`) dan cek apakah lokasi tersebut memiliki berkas yang dapat diunduh (`ArchiveExportService::locationHasDownloadableFiles($assignedLoc)`).
   - Pada UI header halaman:
     - Khusus untuk `auth()->user()?->hasAnyRole(['pengawas', 'koordinator']) && auth()->user()?->can('activities.download-zip')`, tampilkan tombol **Unduh ZIP Lokasi** menuju `route('monitoring.download.location-zip', $assignedLoc)` (jika `$assignedLoc` ada dan memiliki berkas yang bisa diunduh).
   - Pada kolom **Aksi** tabel kegiatan:
     - Khusus untuk `auth()->user()?->hasAnyRole(['pengawas', 'koordinator']) && auth()->user()?->can('activities.download-zip')`, tampilkan tombol **Unduh ZIP** menuju `route('monitoring.download.activity-zip', $activity)` jika kegiatan memiliki berkas yang bisa diunduh.

2. **`resources/views/livewire/activities/show.blade.php`**
   - Ubah gate tombol **Unduh ZIP Kegiatan** dari `@can('monitoring.download')` menjadi `@if (auth()->user()?->canAny(['monitoring.download', 'activities.download-zip']))` agar `pengawas` dan `koordinator` juga dapat mengunduhnya dari halaman detail kegiatan.

---

### Tahap D: Pembaruan & Eksekusi Automated Tests
1. **`tests/Feature/RbacSetupTest.php`**
   - Verifikasi `pengawas` dan `koordinator` memiliki permission `activities.download-zip`, dan tetap tidak memiliki `monitoring.download` maupun `monitoring.view`.
2. **`tests/Feature/MonitoringDashboardAndDownloadTest.php` & `tests/Feature/ActivityAuditLogTest.php`**
   - Hapus/sesuaikan assertion untuk `monitoring.download.berita-acara` yang sudah dihapus.
   - Uji bahwa `pengawas` dan `koordinator` yang ditugaskan pada lokasi dapat mengunduh `activity-zip` dan `location-zip` (untuk lokasinya sendiri), serta ditolak (`403`) untuk lokasi lain, `event-zip`, `media`, dan `attendance-photo`.
   - Uji bahwa tombol pratinjau PDF (`iframe` & `Buka PDF di Tab Baru`) muncul di `activities/show` saat PDF sudah diunggah, dan tombol `Unduh PDF` tidak muncul.
   - Uji bahwa tombol `Unduh ZIP` kegiatan dan `Unduh ZIP Lokasi` muncul di `activities/index` hanya untuk `pengawas` dan `koordinator` (tidak muncul di `activities/index` untuk role monitoring seperti `ppk`/`administrator`).
3. Jalankan `php artisan test` untuk seluruh suite test yang relevan.
